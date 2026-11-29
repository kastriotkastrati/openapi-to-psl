<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Ascii, Diagnostics, Err, Ok};
use type OpenApiToPsl\{GenerationError, GenerationWarning, Result};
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
        $index = Dict\reindex($entries, static fn($it) => $it['name']);
        $compiled = Vec\map($entries, static function ($entry) use ($index) {
            $result = SchemaConverter::convert($entry['schema'], $index);
            if (!$result->ok) {
                return $result;
            }

            return new Ok(['entry' => $entry, 'fragment' => $result->data]);
        });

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
        ): List<string> {
            $calls = SelfCalls::names($expression);
            return Vec\flat_map($calls, static fn($it) => (
                array_key_exists($it, $schemaNames) ? [$schemaNames[$it]] : []
            ));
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

        $endpoints = $endpointMethods->data;
        $roots = Vec\flat_map($endpoints, static fn($it) => $references(
            $it['fragment']['expression'],
        ));

        $used = SchemaCycles::dependencies($graph, $roots);
        $components = Vec\filter($methods, static fn($it) => Iter\contains_key(
            $used,
            $it['entry']['name'],
        ));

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
}
