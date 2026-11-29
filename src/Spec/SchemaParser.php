<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Diagnostics, Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\{CompositionKeyword, NamedSchema, SchemaComposition};
use Psl\Type;
use Psl\Vec;
use stdClass;

type OpenApiDialect = '3.0'|'3.1';

final class SchemaParser
{
    public const bool ALLOW_UNKNOWN_FIELDS = true;

    public function __construct(
        private readonly OpenApiDialect $dialect,
        private readonly bool $fromYaml = false,
    ) {}

    public function parseNamed(
        stdClass $object,
        string $pointer,
    ): Result<List<NamedSchema>, NonEmptyList<GenerationError>> {
        $keyType = Type\array_key();
        $schemaType = self::schemaType();
        $entriesType = Type\dict($keyType, $schemaType);
        $fields = get_object_vars($object);
        $entries = Result::from(static fn() => $entriesType->assert($fields));
        if (!$entries->ok) {
            $error = ParseFailure::from(
                'INVALID_SCHEMA',
                $pointer,
                $entries->error,
            );

            return new Err([$error]);
        }

        $named = Vec\map_with_key($entries->data, function (
            $key,
            $raw,
        ) use ($pointer) {
            $name = "{$key}";
            $schemaPointer = JsonPointer::append($pointer, $name);
            $schema = $this->parseSchema($raw, $schemaPointer);
            if (!$schema->ok) {
                return $schema;
            }

            return new Ok(['name' => $name, 'schema' => $schema->data]);
        });

        return Diagnostics::collect($named);
    }

    public function parseSchema(
        stdClass|bool $raw,
        string $pointer,
    ): Result<SchemaNode|BooleanSchema, NonEmptyList<GenerationError>> {
        if (!$raw instanceof stdClass) {
            if ($this->dialect === '3.0') {
                return new Err([[
                    'code' => 'BOOLEAN_SCHEMA',
                    'pointer' => $pointer,
                ]]);
            }

            return new Ok(new BooleanSchema($pointer, $raw));
        }

        $fields = get_object_vars($raw);
        $hasConst = array_key_exists('const', $fields);
        if ($hasConst && $this->dialect === '3.0') {
            return new Err([[
                'code' => 'UNSUPPORTED_KEYWORD',
                'pointer' => JsonPointer::append($pointer, 'const'),
                'keyword' => 'const',
            ]]);
        }

        $hasPrefixItems = array_key_exists('prefixItems', $fields);
        if ($hasPrefixItems && $this->dialect === '3.0') {
            return new Err([[
                'code' => 'UNSUPPORTED_KEYWORD',
                'pointer' => JsonPointer::append($pointer, 'prefixItems'),
                'keyword' => 'prefixItems',
            ]]);
        }

        $schemaType = self::schemaType();
        $branchesType = Type\non_empty_vec($schemaType);
        $compositionType = Type\optional($branchesType);
        $unsignedType = Type\uint();
        $lengthType = Type\optional($unsignedType);
        $nodeType = Type\shape([
            '$ref' => Type\nullish(Type\string()),
            'type' => Type\nullish(Type\union(
                Type\string(),
                Type\vec(Type\string()),
            )),
            'nullable' => Type\nullish(Type\bool()),
            'const' => Type\optional(Type\nullable(Type\scalar())),
            'enum' => Type\nullish(Type\non_empty_vec(
                Type\nullable(Type\scalar()),
            )),
            'properties' => Type\nullish(Type\instance_of(stdClass::class)),
            'required' => Type\nullish(Type\vec(Type\string())),
            'prefixItems' => $compositionType,
            'items' => $hasPrefixItems
                ? Type\optional($schemaType)
                : Type\nullish($schemaType),
            'additionalProperties' => Type\nullish($schemaType),
            'minLength' => $lengthType,
            'maxLength' => $lengthType,
            'minItems' => $lengthType,
            'maxItems' => $lengthType,
            'not' => Type\optional($schemaType),
            'pattern' => Type\nullish(Type\string()),
            'anyOf' => $compositionType,
            'oneOf' => $compositionType,
            'allOf' => $compositionType,
        ], self::ALLOW_UNKNOWN_FIELDS);

        $parsed = Result::from(static fn() => $nodeType->assert($fields));
        if (!$parsed->ok) {
            $error = ParseFailure::from(
                'INVALID_SCHEMA',
                $pointer,
                $parsed->error,
            );

            return new Err([$error]);
        }

        $constraints = NumericConstraints::parse($fields, $pointer, [
            'dialect' => $this->dialect,
            'yamlInteger' =>
                $this->fromYaml && $parsed->data['type'] === 'integer',
        ]);

        if (!$constraints->ok) {
            return $constraints;
        }

        $values = $parsed->data;
        $isNonFinite =
            array_key_exists('const', $values)
            && Type\float()->matches($values['const'])
            && !is_finite($values['const']);

        if ($isNonFinite) {
            return new Err([[
                'code' => 'INVALID_SCHEMA',
                'pointer' => JsonPointer::append($pointer, 'const'),
                'reason' => 'expected a finite number',
            ]]);
        }

        $keys = Vec\keys($fields);
        $keywords = Vec\map($keys, static fn($it) => "{$it}");
        $type = $values['type'];
        $types = (static function () use ($type) {
            if ($type === null) {
                return [];
            }

            if (Type\string()->matches($type)) {
                return [$type];
            }

            return $type;
        })();

        $rawProperties = $values['properties'];
        $rawPrefix = array_key_exists('prefixItems', $values)
            ? $values['prefixItems']
            : [];

        $rawItems = array_key_exists('items', $values)
            ? $values['items']
            : null;

        $rawAdditional = $values['additionalProperties'];
        $rawRequired = $values['required'];
        $propertiesPointer = JsonPointer::append($pointer, 'properties');
        $prefixPointer = JsonPointer::append($pointer, 'prefixItems');
        $itemsPointer = JsonPointer::append($pointer, 'items');
        $additionalPointer = JsonPointer::append(
            $pointer,
            'additionalProperties',
        );

        $properties = $rawProperties === null
            ? new Ok([])
            : $this->parseNamed($rawProperties, $propertiesPointer);

        $prefixResults = Vec\map_with_key($rawPrefix, function (
            $position,
            $child,
        ) use ($prefixPointer) {
            $childPointer = JsonPointer::append($prefixPointer, "{$position}");
            return $this->parseSchema($child, $childPointer);
        });

        $prefix = Diagnostics::collect($prefixResults);
        $items = $rawItems === null
            ? new Ok(null)
            : $this->parseSchema($rawItems, $itemsPointer);

        $additional = match ($rawAdditional) {
            null => new Ok(null),
            true, false => new Ok(new BooleanSchema(
                $additionalPointer,
                $rawAdditional,
            )),
            default => $this->parseSchema($rawAdditional, $additionalPointer),
        };

        $anyOf = array_key_exists('anyOf', $values)
            ? $this->parseComposition('anyOf', $values['anyOf'], $pointer)
            : null;

        $oneOf = array_key_exists('oneOf', $values)
            ? $this->parseComposition('oneOf', $values['oneOf'], $pointer)
            : null;

        $allOf = array_key_exists('allOf', $values)
            ? $this->parseComposition('allOf', $values['allOf'], $pointer)
            : null;

        $compositionResults = Vec\filter_nulls([$anyOf, $oneOf, $allOf]);
        $compositions = Diagnostics::collect($compositionResults);
        $negated = array_key_exists('not', $values)
            ? $this->parseSchema($values['not'], JsonPointer::append(
                $pointer,
                'not',
            ))
            : new Ok(null);

        $childErrors = Diagnostics::errorsOf([$items, $additional, $negated]);
        $prefixErrors = $prefix->ok ? [] : $prefix->error;
        $itemErrors = Vec\concat($prefixErrors, $childErrors);
        if (!$compositions->ok) {
            $propertyErrors = $properties->ok ? [] : $properties->error;
            $compositionErrors = $compositions->error;
            $errors = [
                ...$propertyErrors,
                ...$itemErrors,
                ...$compositionErrors,
            ];

            return new Err($errors);
        }

        if (!$properties->ok) {
            $errors = [...$properties->error, ...$itemErrors];
            return new Err($errors);
        }

        if (!$prefix->ok) {
            $errors = [...$prefix->error, ...$childErrors];
            return new Err($errors);
        }

        if ($childErrors !== []) {
            return new Err($childErrors);
        }

        $propertyList = $properties->data;
        $constant = array_key_exists('const', $values)
            ? ['const' => $values['const']]
            : [];

        $required = $rawRequired === null ? [] : Vec\unique($rawRequired);
        $schema = new SchemaNode($pointer, $keywords, [
            'ref' => $values['$ref'],
            'types' => $types,
            'nullable' => $values['nullable'] === true,
            ...$constant,
            'enum' => $values['enum'],
            'properties' => $propertyList,
            'required' => $required,
            'prefixItems' => $prefix->data,
            'items' => $items->data,
            'additionalProperties' => $additional->data,
            'minLength' => array_key_exists('minLength', $values)
                ? $values['minLength']
                : null,
            'maxLength' => array_key_exists('maxLength', $values)
                ? $values['maxLength']
                : null,
            'minItems' => array_key_exists('minItems', $values)
                ? $values['minItems']
                : null,
            'maxItems' => array_key_exists('maxItems', $values)
                ? $values['maxItems']
                : null,
            'numericConstraints' => $constraints->data,
            'compositions' => $compositions->data,
            'not' => $negated->data,
            'pattern' => $values['pattern'],
        ]);

        return new Ok($schema);
    }

    private function parseComposition(
        CompositionKeyword $keyword,
        NonEmptyList<stdClass|bool> $raw,
        string $pointer,
    ): Result<SchemaComposition, NonEmptyList<GenerationError>> {
        $keywordPointer = JsonPointer::append($pointer, $keyword);
        $firstPointer = JsonPointer::append($keywordPointer, '0');
        $first = $this->parseSchema($raw[0], $firstPointer);
        $rest = Vec\drop($raw, n: 1);
        $parsed = Vec\map_with_key($rest, function (
            $index,
            $branch,
        ) use ($keywordPointer) {
            $position = $index + 1;
            $branchPointer = JsonPointer::append(
                $keywordPointer,
                "{$position}",
            );

            return $this->parseSchema($branch, $branchPointer);
        });

        $remaining = Diagnostics::collect($parsed);
        if (!$first->ok) {
            $remainingErrors = $remaining->ok ? [] : $remaining->error;
            $errors = [...$first->error, ...$remainingErrors];
            return new Err($errors);
        }

        if (!$remaining->ok) {
            return $remaining;
        }

        $schemas = [$first->data, ...$remaining->data];
        return new Ok(['keyword' => $keyword, 'schemas' => $schemas]);
    }

    private static function schemaType(): Type\TypeInterface<stdClass|bool> {
        $object = Type\instance_of(stdClass::class);
        $boolean = Type\bool();
        return Type\union($object, $boolean);
    }
}
