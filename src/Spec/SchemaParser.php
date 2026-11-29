<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Diagnostics, Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\NamedSchema;
use Psl\Type;
use Psl\Vec;
use stdClass;

final class SchemaParser
{
    public const bool ALLOW_UNKNOWN_FIELDS = true;

    public static function parseNamed(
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

        $named = Vec\map_with_key($entries->data, static function (
            $key,
            $raw,
        ) use ($pointer) {
            $name = "{$key}";
            $schemaPointer = JsonPointer::append($pointer, $name);
            $schema = self::parseSchema($raw, $schemaPointer);
            if (!$schema->ok) {
                return $schema;
            }

            return new Ok(['name' => $name, 'schema' => $schema->data]);
        });

        return Diagnostics::collect($named);
    }

    public static function parseSchema(
        stdClass|bool $raw,
        string $pointer,
    ): Result<SchemaNode|BooleanSchema, NonEmptyList<GenerationError>> {
        if (!$raw instanceof stdClass) {
            $schema = new BooleanSchema($pointer, $raw);
            return new Ok($schema);
        }

        $fields = get_object_vars($raw);
        $schemaType = self::schemaType();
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
            'minLength' => Type\nullish(Type\uint()),
            'minimum' => Type\nullish(Type\num()),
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
            : self::parseNamed($rawProperties, $propertiesPointer);

        $items = $rawItems === null
            ? new Ok(null)
            : self::parseSchema($rawItems, $itemsPointer);

        $additional = $rawAdditional === null
            ? new Ok(null)
            : self::parseSchema($rawAdditional, $additionalPointer);

        $childErrors = Diagnostics::errorsOf([$items, $additional]);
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
            'minLength' => $values['minLength'],
            'minimum' => $values['minimum'],
        ]);

        return new Ok($schema);
    }

    private static function schemaType(): Type\TypeInterface<stdClass|bool> {
        $object = Type\instance_of(stdClass::class);
        $boolean = Type\bool();
        return Type\union($object, $boolean);
    }
}
