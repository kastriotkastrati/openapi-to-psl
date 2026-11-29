<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Err, Ok};

use OpenApiToPsl\Spec\{BooleanSchema, JsonPointer, SchemaNode};
use Psl\Iter;
use Psl\Str\Byte;
use Psl\Vec;
















final class SchemaConverter
{
    private const array UNSUPPORTED_KEYWORDS = [
        'oneOf',
        'anyOf',
        'allOf',
        'not',
        'discriminator',
        'prefixItems',
    ];
    private const array ANNOTATIONS = [
        'title',
        'description',
        'default',
        'example',
        'examples',
        'deprecated',
        'externalDocs',
        'xml',
        '$comment',
    ];

    public static function convert(
        SchemaNode|BooleanSchema $schema,
        mixed $index,
    ): mixed {
        if ($schema instanceof BooleanSchema) {
            return new Err([[
                'code' => 'BOOLEAN_SCHEMA',
                'pointer' => $schema->pointer,
            ]]);
        }

        $unsupported = Vec\flat_map(
            $schema->keywords,
            static function ($keyword) use ($schema) {
                $isSupported = !Iter\contains(
                    self::UNSUPPORTED_KEYWORDS,
                    $keyword,
                );

                if ($isSupported) {
                    return [];
                }

                $pointer = JsonPointer::append($schema->pointer, $keyword);
                return [[
                    'code' => 'UNSUPPORTED_KEYWORD',
                    'pointer' => $pointer,
                    'keyword' => $keyword,
                ]];
            },
        );

        if ($unsupported !== []) {
            return new Err($unsupported);
        }

        $lowered = (static function () use ($schema, $index) {
            $ref = $schema->values['ref'];
            if ($ref !== null) {
                return RefConverter::convert($schema, $ref, $index);
            }

            $enum = $schema->values['enum'];
            if ($enum !== null) {
                return EnumConverter::convert($schema, $enum);
            }

            return TypeConverter::convert($schema, $index);
        })();

        if (!$lowered->ok) {
            return $lowered;
        }

        $fragment = $lowered->data['fragment'];
        $consumed = $lowered->data['consumed'];
        $warnings = Vec\flat_map(
            $schema->keywords,
            static function ($keyword) use ($schema, $consumed) {
                $isChecked =
                    Iter\contains($consumed, $keyword)
                    || self::isAnnotation($keyword);

                if ($isChecked) {
                    return [];
                }

                $pointer = JsonPointer::append($schema->pointer, $keyword);
                return [[
                    'code' => 'UNCHECKED_KEYWORD',
                    'pointer' => $pointer,
                    'keyword' => $keyword,
                ]];
            },
        );

        $allWarnings = Vec\concat($warnings, $fragment['warnings']);
        return new Ok([...$fragment, 'warnings' => $allWarnings]);
    }

    public static function isAnnotation(string $keyword): bool {
        return (
            Iter\contains(self::ANNOTATIONS, $keyword)
            || Byte\starts_with($keyword, 'x-')
        );
    }
}
