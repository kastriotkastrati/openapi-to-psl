<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Diagnostics, Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\EndpointValidator;
use Psl\Dict;
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Type;
use Psl\Vec;
use stdClass;

type ParsedParameter = array{
    in: 'path'|'query'|'header',
    name: string,
    required: bool,
    pointer: string,
    schema: SchemaNode|BooleanSchema,
};

final class ParameterParser
{
    private const array<string, string> SUFFIXES = [
        'path' => 'PathParameters',
        'query' => 'QueryParameters',
        'header' => 'RequestHeaders',
    ];
    private const List<string> UNSUPPORTED_FIELDS = [
        'content',
        'style',
        'explode',
        'allowReserved',
        'allowEmptyValue',
    ];

    public function __construct(
        private readonly SchemaParser $schemas,
        private readonly EndpointReferenceResolver $references,
    ) {}

    public function parse(array{
        path: string,
        pathItem: stdClass,
        operation: stdClass,
        pathPointer: string,
        operationPointer: string,
        prefix: string,
    } $input): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $path = $this->parseList($input['pathItem'], $input['pathPointer']);
        $operation = $this->parseList(
            $input['operation'],
            $input['operationPointer'],
        );

        if (!$path->ok) {
            $operationErrors = $operation->ok ? [] : $operation->error;
            $errors = [...$path->error, ...$operationErrors];
            return new Err($errors);
        }

        if (!$operation->ok) {
            return $operation;
        }

        $parameters = Dict\merge($path->data, $operation->data);
        $groups = Dict\group_by($parameters, static fn($it) => $it['in']);
        $declared = array_key_exists('path', $groups) ? $groups['path'] : [];
        $declaredNames = Vec\map($declared, static fn($it) => $it['name']);
        $expected = self::pathParameterNames($input['path']);
        if ($expected === null) {
            return new Err([[
                'code' => 'INVALID_ENDPOINT',
                'pointer' => $input['pathPointer'],
                'reason' => 'use balanced braces and non-empty path parameters',
            ]]);
        }

        $missing = Vec\filter(
            $expected,
            static fn($it) => !Iter\contains($declaredNames, $it),
        );

        $unexpected = Vec\filter(
            $declaredNames,
            static fn($it) => !Iter\contains($expected, $it),
        );

        if ($missing !== [] || $unexpected !== []) {
            $expectedList = Str\join($expected, ', ');
            $actualList = Str\join($declaredNames, ', ');
            $pointer = JsonPointer::append(
                $input['operationPointer'],
                'parameters',
            );

            return new Err([[
                'code' => 'INVALID_ENDPOINT',
                'pointer' => $pointer,
                'reason' => "path parameters must match the path template (expected [{$expectedList}], declared [{$actualList}])",
            ]]);
        }

        $validators = Vec\map_with_key(self::SUFFIXES, static function (
            $location,
            $suffix,
        ) use ($groups, $input) {
            $group = array_key_exists($location, $groups)
                ? $groups[$location]
                : [];

            if ($group === []) {
                return null;
            }

            $method = "{$input['prefix']}{$suffix}";
            return self::validator($group, $method, $input['operationPointer']);
        });

        return new Ok(Vec\filter_nulls($validators));
    }

    private static function pathParameterNames(string $path): ?List<string> {
        $chunks = Byte\split($path, '{');
        $literal = Iter\first($chunks);
        if ($literal !== null && Byte\contains($literal, '}')) {
            return null;
        }

        $parameterChunks = Vec\drop($chunks, n: 1);
        $text = Type\string();
        $pair = Type\shape([$text, $text]);
        $candidates = Vec\map($parameterChunks, static function ($chunk) use (
            $pair,
        ) {
            $parts = Byte\split($chunk, '}', limit: 2);
            if (!$pair->matches($parts)) {
                return null;
            }

            $name = $parts[0];
            $tail = $parts[1];
            $isValid = !Str\is_empty($name) && !Byte\contains($tail, '}');
            return $isValid ? $name : null;
        });

        $names = Vec\filter_nulls($candidates);
        $hasInvalid = Iter\count($names) !== Iter\count($candidates);
        return $hasInvalid ? null : $names;
    }

    private function parseList(
        stdClass $object,
        string $pointer,
    ): Result<array<string, ParsedParameter>, NonEmptyList<GenerationError>> {
        $listType = Type\vec(Type\instance_of(stdClass::class));
        $ownerType = Type\shape([
            'parameters' => Type\optional($listType),
        ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

        $fields = get_object_vars($object);
        $owner = Result::from(static fn() => $ownerType->assert($fields));
        if (!$owner->ok) {
            $error = ParseFailure::from(
                'INVALID_ENDPOINT',
                $pointer,
                $owner->error,
            );

            return new Err([$error]);
        }

        $values = $owner->data;
        $list = array_key_exists('parameters', $values)
            ? $values['parameters']
            : [];

        $listPointer = JsonPointer::append($pointer, 'parameters');
        $parsed = Vec\map_with_key($list, function (
            $position,
            $entry,
        ) use ($listPointer) {
            $entryPointer = JsonPointer::append($listPointer, "{$position}");
            return $this->parseParameter($entry, $entryPointer);
        });

        $parameters = Diagnostics::collect($parsed);
        if (!$parameters->ok) {
            return $parameters;
        }

        $key =
            static fn(ParsedParameter $it): string => "{$it['in']}:{$it['name']}";

        $byKey = Dict\group_by($parameters->data, $key);
        $duplicates = Vec\flat_map($byKey, static function ($group) {
            $duplicates = Vec\drop($group, n: 1);
            return Vec\map($duplicates, static fn($it) => [
                'code' => 'INVALID_ENDPOINT',
                'pointer' => $it['pointer'],
                'reason' => "duplicate `{$it['in']}` parameter `{$it['name']}`",
            ]);
        });

        if ($duplicates !== []) {
            return new Err($duplicates);
        }

        return new Ok(Dict\reindex($parameters->data, $key));
    }

    private function parseParameter(
        stdClass $raw,
        string $pointer,
    ): Result<ParsedParameter, NonEmptyList<GenerationError>> {
        $parameter = $this->references->resolve($raw, 'parameters', $pointer);
        if (!$parameter->ok) {
            return $parameter;
        }

        $fields = get_object_vars($parameter->data);
        $unsupported = Vec\flat_map(self::UNSUPPORTED_FIELDS, static function (
            $key,
        ) use ($fields, $pointer) {
            if (!Iter\contains_key($fields, $key)) {
                return [];
            }

            return [[
                'code' => 'UNSUPPORTED_ENDPOINT',
                'pointer' => JsonPointer::append($pointer, $key),
                'reason' => "parameter field `{$key}` is not supported",
            ]];
        });

        if ($unsupported !== []) {
            return new Err($unsupported);
        }

        $schemaType = Type\union(
            Type\instance_of(stdClass::class),
            Type\bool(),
        );

        $parameterType = Type\shape([
            'name' => Type\non_empty_string(),
            'in' => Type\string(),
            'required' => Type\optional(Type\bool()),
            'schema' => Type\optional($schemaType),
        ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

        $parsed = Result::from(static fn() => $parameterType->assert($fields));
        if (!$parsed->ok) {
            $error = ParseFailure::from(
                'INVALID_ENDPOINT',
                $pointer,
                $parsed->error,
            );

            return new Err([$error]);
        }

        $values = $parsed->data;
        $location = $values['in'];
        if (
            $location !== 'path'
            && $location !== 'query'
            && $location !== 'header'
        ) {
            return new Err([[
                'code' => 'UNSUPPORTED_ENDPOINT',
                'pointer' => JsonPointer::append($pointer, 'in'),
                'reason' => "parameter location `{$location}` is not supported",
            ]]);
        }

        $required =
            array_key_exists('required', $values) && $values['required'];

        if ($location === 'path' && !$required) {
            return new Err([[
                'code' => 'INVALID_ENDPOINT',
                'pointer' => JsonPointer::append($pointer, 'required'),
                'reason' => 'path parameters must specify `required: true`',
            ]]);
        }

        $schemaPointer = JsonPointer::append($pointer, 'schema');
        if (!array_key_exists('schema', $values)) {
            return new Err([[
                'code' => 'INVALID_ENDPOINT',
                'pointer' => $schemaPointer,
                'reason' => 'a parameter must specify `schema`',
            ]]);
        }

        $schema = $this->schemas->parseSchema(
            $values['schema'],
            $schemaPointer,
        );

        if (!$schema->ok) {
            return $schema;
        }

        return new Ok([
            'in' => $location,
            'name' => $values['name'],
            'required' => $required,
            'pointer' => $pointer,
            'schema' => $schema->data,
        ]);
    }

    private static function validator(
        List<ParsedParameter> $parameters,
        string $method,
        string $pointer,
    ): EndpointValidator {
        $properties = Vec\map($parameters, static function ($parameter) {
            $name = $parameter['name'];
            $schema = $parameter['schema'];
            return ['name' => $name, 'schema' => $schema];
        });

        $required = Vec\flat_map($parameters, static fn($it) => (
            $it['required'] ? [$it['name']] : []
        ));

        $schema = new SchemaNode(
            $pointer,
            ['type', 'properties', 'required'],
            [
                'ref' => null,
                'types' => ['object'],
                'nullable' => false,
                'enum' => null,
                'properties' => $properties,
                'required' => $required,
                'prefixItems' => [],
                'items' => null,
                'additionalProperties' => null,
                'minLength' => null,
                'maxLength' => null,
                'minItems' => null,
                'maxItems' => null,
                'numericConstraints' => [],
                'compositions' => [],
            ],
        );

        return [
            'method' => $method,
            'coerce' => true,
            'pointer' => $pointer,
            'schema' => $schema,
        ];
    }
}
