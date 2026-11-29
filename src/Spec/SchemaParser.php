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

    public function __construct(private readonly OpenApiDialect $dialect) {}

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
            $schema = new BooleanSchema($pointer, $raw);
            return new Ok($schema);
        }

        $fields = get_object_vars($raw);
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
            'enum' => Type\nullish(Type\non_empty_vec(
                Type\nullable(Type\scalar()),
            )),
            'properties' => Type\nullish(Type\instance_of(stdClass::class)),
            'required' => Type\nullish(Type\vec(Type\string())),
            'items' => Type\nullish($schemaType),
            'additionalProperties' => Type\nullish($schemaType),
            'minLength' => $lengthType,
            'maxLength' => $lengthType,
            'minItems' => $lengthType,
            'maxItems' => $lengthType,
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

        $constraints = NumericConstraints::parse(
            $fields,
            $pointer,
            $this->dialect,
        );

        if (!$constraints->ok) {
            return $constraints;
        }

        $values = $parsed->data;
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
        $rawItems = $values['items'];
        $rawAdditional = $values['additionalProperties'];
        $rawRequired = $values['required'];
        $propertiesPointer = JsonPointer::append($pointer, 'properties');
        $itemsPointer = JsonPointer::append($pointer, 'items');
        $additionalPointer = JsonPointer::append(
            $pointer,
            'additionalProperties',
        );

        $properties = $rawProperties === null
            ? new Ok([])
            : $this->parseNamed($rawProperties, $propertiesPointer);

        $items = $rawItems === null
            ? new Ok(null)
            : $this->parseSchema($rawItems, $itemsPointer);

        $additional = $rawAdditional === null
            ? new Ok(null)
            : $this->parseSchema($rawAdditional, $additionalPointer);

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
        $childErrors = Diagnostics::errorsOf([$items, $additional]);
        if (!$compositions->ok) {
            $propertyErrors = $properties->ok ? [] : $properties->error;
            $compositionErrors = $compositions->error;
            $errors = [
                ...$propertyErrors,
                ...$childErrors,
                ...$compositionErrors,
            ];

            return new Err($errors);
        }

        if (!$properties->ok) {
            $errors = [...$properties->error, ...$childErrors];
            return new Err($errors);
        }

        if ($childErrors !== []) {
            return new Err($childErrors);
        }

        $propertyList = $properties->data;
        $required = $rawRequired === null ? [] : Vec\unique($rawRequired);
        $schema = new SchemaNode($pointer, $keywords, [
            'ref' => $values['$ref'],
            'types' => $types,
            'nullable' => $values['nullable'] === true,
            'enum' => $values['enum'],
            'properties' => $propertyList,
            'required' => $required,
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
