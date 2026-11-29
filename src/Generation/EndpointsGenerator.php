<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Ascii, Diagnostics, Err, Ok};
use type OpenApiToPsl\Generation\{ComponentMethod, Entry, SchemaIndex, SchemaReference};
use type OpenApiToPsl\{GenerationError, GenerationWarning, Result};
use OpenApiToPsl\Spec\{BooleanSchema, SchemaNode};
use type OpenApiToPsl\Spec\ParsedSpec;
use PhpParser\Node\Expr;
use Psl\Dict;
use Psl\Iter;
use Psl\Str\Byte;
use Psl\Vec;

type Generated = array{source: string, warnings: List<GenerationWarning>};

final class EndpointsGenerator
{
    public static function generate(
        ParsedSpec $spec,
        string $namespace,
    ): Result<Generated, NonEmptyList<GenerationError>> {
        $segments = Byte\split($namespace, '\\');
        $isNamespace = Iter\all($segments, static fn($segment) => Ascii::isIdentifier(
            $segment,
            leadingExtra: '_',
            trailingExtra: '',
        ));

        if (!$isNamespace) {
            return new Err([[
                'code' => 'INVALID_NAMESPACE',
                'pointer' => '',
                'name' => $namespace,
            ]]);
        }

        $named = SchemaNames::entries($spec['schemas']);
        if (!$named->ok) {
            return $named;
        }

        $entries = $named->data;
        $byName = Dict\reindex($entries, static fn($it) => $it['name']);
        $index = [
            'entries' => $byName,
            'descended' => false,
            'deferredDocs' => [],
        ];

        $compiled = Vec\map($entries, static fn($entry) => self::compile(
            $entry,
            $index,
        ));

        $methods = Vec\flat_map($compiled, static fn($result) => (
            $result->ok ? [$result->data] : []
        ));

        $schemaNames = Dict\pull(
            $entries,
            static fn($it) => $it['name'],
            static fn($it) => $it['method'],
        );

        $references = static function (Expr $expression) use (
            $schemaNames,
        ): List<SchemaReference> {
            $calls = SelfCalls::references($expression);
            return Vec\flat_map($calls, static function ($call) use (
                $schemaNames,
            ) {
                $method = $call['method'];
                if (!array_key_exists($method, $schemaNames)) {
                    return [];
                }

                return [[
                    'name' => $schemaNames[$method],
                    'descended' => $call['descended'],
                ]];
            });
        };

        $nodes = Vec\map($methods, static function ($method) use ($references) {
            $entry = $method['entry'];
            $pointer = $entry['schema']->pointer;
            $refs = $references($method['fragment']['expression']);
            return [$entry['name'], ['pointer' => $pointer, 'refs' => $refs]];
        });

        $graph = Dict\from_entries($nodes);
        $conversionErrors = Diagnostics::errorsOf($compiled);
        $cycleErrors = SchemaCycles::errors($graph);
        $errors = Vec\concat($conversionErrors, $cycleErrors);
        if ($errors !== []) {
            return new Err($errors);
        }

        $validators = $spec['validators'];
        $groups = Dict\group_by($validators, static fn($it) => Byte\lowercase(
            $it['method'],
        ));

        $duplicates = Vec\flat_map($groups, static fn($it) => Vec\drop($it, 1));
        if ($duplicates !== []) {
            $errors = Vec\map($duplicates, static fn($it) => [
                'code' => 'INVALID_ENDPOINT',
                'pointer' => $it['pointer'],
                'reason' => "duplicate validator method `{$it['method']}()`",
            ]);

            return new Err($errors);
        }

        $endpointResults = Vec\map($validators, static function ($validator) use (
            $index,
        ) {
            $converted = SchemaConverter::convert($validator['schema'], $index);
            if (!$converted->ok) {
                return $converted;
            }

            return new Ok([
                'method' => $validator['method'],
                'coerce' => $validator['coerce'],
                'fragment' => $converted->data,
            ]);
        });

        $endpointMethods = Diagnostics::collect($endpointResults);
        if (!$endpointMethods->ok) {
            return $endpointMethods;
        }

        $deferred = SchemaCycles::deferredReferences($graph);
        $reachable = Vec\map($endpointMethods->data, static function ($it) use (
            $references,
            $graph,
            $deferred,
        ) {
            $refs = $references($it['fragment']['expression']);
            $roots = Vec\map($refs, static fn($ref) => $ref['name']);
            $dependencies = SchemaCycles::dependencies($graph, $roots);
            $isRecursive = Iter\any(
                Vec\keys($dependencies),
                static fn($name) => array_key_exists($name, $deferred),
            );

            return [
                'endpoint' => [...$it, 'recursive' => $isRecursive],
                'dependencies' => $dependencies,
            ];
        });

        $endpoints = Vec\map($reachable, static fn($it) => $it['endpoint']);
        $used = Dict\merge(
            [],
            ...Vec\map($reachable, static fn($it) => $it['dependencies']),
        );

        $components = Vec\flat_map($methods, static fn($it) => (
            array_key_exists($it['entry']['name'], $used) ? [$it] : []
        ));

        $rewritten = Vec\map($components, static function ($it) use (
            $deferred,
            $byName,
            $index,
        ) {
            $entry = $it['entry'];
            $name = $entry['name'];
            if (!array_key_exists($name, $deferred)) {
                return new Ok($it);
            }

            $targets = $deferred[$name];
            $targetEntries = Dict\select_keys($byName, $targets);
            $docs = Dict\map($targetEntries, static fn($target) => self::deferredDoc(
                $target['schema'],
            ));

            return self::compile($entry, [...$index, 'deferredDocs' => $docs]);
        });

        $renderable = Diagnostics::collect($rewritten);
        if (!$renderable->ok) {
            return $renderable;
        }

        $components = $renderable->data;
        $allMethods = Vec\concat($components, $endpoints);
        $warnings = Vec\flat_map(
            $allMethods,
            static fn($it) => $it['fragment']['warnings'],
        );

        $rendered = EndpointsRenderer::render(
            $namespace,
            $components,
            $endpoints,
        );

        if (!$rendered->ok) {
            return $rendered;
        }

        return new Ok(['source' => $rendered->data, 'warnings' => $warnings]);
    }

    private static function compile(
        Entry $entry,
        SchemaIndex $index,
    ): Result<ComponentMethod, NonEmptyList<GenerationError>> {
        $result = SchemaConverter::convert($entry['schema'], $index);
        if (!$result->ok) {
            return $result;
        }

        return new Ok(['entry' => $entry, 'fragment' => $result->data]);
    }

    private static function deferredDoc(SchemaNode|BooleanSchema $schema): string {
        // Acyclic PHPDoc aliases preserve the outer structure, but cannot name
        // the recursive child type. Widen only deferred reference positions.
        $json = 'array<array-key, mixed>|bool|float|int|string|null';
        if (
            $schema instanceof BooleanSchema
            || $schema->values['compositions'] !== []
        ) {
            return $json;
        }

        $types = $schema->values['types'];
        $type = (static function () use ($types) {
            if (Iter\contains($types, 'array')) {
                return 'list<mixed>';
            }

            return Iter\contains($types, 'object')
                ? 'array<array-key, mixed>'
                : null;
        })();

        if ($type === null) {
            return $json;
        }

        return TypeConverter::isNullable($schema) ? "{$type}|null" : $type;
    }
}
