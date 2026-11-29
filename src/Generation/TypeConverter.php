<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Err, Ok};
use type OpenApiToPsl\Generation\{Lowered, SchemaIndex};
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\{JsonPointer, SchemaNode};
use Psl\Iter;
use Psl\Str;
use Psl\Vec;

final class TypeConverter
{
    public static function convert(
        SchemaNode $node,
        SchemaIndex $index,
    ): Result<Lowered, NonEmptyList<GenerationError>> {
        $types = $node->values['types'];
        $hasTypes = $types !== [];
        if (!$hasTypes) {
            return new Err([[
                'code' => 'MISSING_TYPE',
                'pointer' => $node->pointer,
            ]]);
        }

        if ($types === ['null']) {
            $expression = PhpCode::typeCall('null', []);
            $fragment = PhpCode::fragment($expression, 'null');
            return new Ok([
                'fragment' => $fragment,
                'consumed' => ['type', 'nullable'],
            ]);
        }

        $nonNullTypes = Vec\filter($types, static fn($it) => $it !== 'null');
        $hasOneType = count($nonNullTypes) === 1;
        $type = Iter\first($nonNullTypes);
        if ($type === null || !$hasOneType) {
            $error = self::unsupportedType($node);
            return new Err([$error]);
        }

        $lowered = match ($type) {
            'string', 'integer', 'number', 'boolean' => self::convertScalar(
                $node,
                $type,
            ),
            'array' => self::convertArray($node, $index),
            'object' => ObjectConverter::convert($node, $index),
            default => (static function () use ($node) {
                $error = self::unsupportedType($node);
                return new Err([$error]);
            })(),
        };

        if (!$lowered->ok) {
            return $lowered;
        }

        $value = $lowered->data;
        $fragment = $value['fragment'];
        $isNullable = self::isNullable($node);
        $output = $isNullable ? PhpCode::nullable($fragment) : $fragment;
        $consumed = Vec\concat(['type', 'nullable'], $value['consumed']);
        return new Ok(['fragment' => $output, 'consumed' => $consumed]);
    }

    public static function isNullable(SchemaNode $node): bool {
        return (
            $node->values['nullable']
            || Iter\contains($node->values['types'], 'null')
        );
    }

    public static function unsupportedType(SchemaNode $node): GenerationError {
        $types = Str\join($node->values['types'], ', ');
        $pointer = JsonPointer::append($node->pointer, 'type');
        return [
            'code' => 'UNSUPPORTED_TYPE',
            'pointer' => $pointer,
            'type' => $types,
        ];
    }

    private static function convertScalar(
        SchemaNode $node,
        'string'|'integer'|'number'|'boolean' $type,
    ): Ok<Lowered> {
        $bounds = $node->values['numericConstraints'];
        $minimum = array_key_exists('minimum', $bounds)
            ? $bounds['minimum']
            : null;

        $scalar = match ($type) {
            'string' => (static function () use ($node) {
                $minLength = $node->values['minLength'];
                $isNonEmpty = $minLength !== null && $minLength > 0;
                $isMinLengthChecked = $minLength === 0 || $minLength === 1;
                $consumed = $isMinLengthChecked ? ['minLength'] : [];
                return (
                    $isNonEmpty
                        ? [
                            'function' => 'non_empty_string',
                            'doc' => 'non-empty-string',
                            'consumed' => $consumed,
                        ]
                        : [
                            'function' => 'string',
                            'doc' => 'string',
                            'consumed' => $consumed,
                        ]
                );
            })(),
            'integer' => match ($minimum) {
                1 => [
                    'function' => 'positive_int',
                    'doc' => 'positive-int',
                    'consumed' => ['minimum'],
                ],
                0 => [
                    'function' => 'uint',
                    'doc' => 'non-negative-int',
                    'consumed' => ['minimum'],
                ],
                default => [
                    'function' => 'int',
                    'doc' => 'int',
                    'consumed' => [],
                ],
            },
            'number' => [
                'function' => 'num',
                'doc' => 'int|float',
                'consumed' => [],
            ],
            'boolean' => [
                'function' => 'bool',
                'doc' => 'bool',
                'consumed' => [],
            ],
        };

        $expression = PhpCode::typeCall($scalar['function'], []);
        $fragment = PhpCode::fragment($expression, $scalar['doc']);
        return new Ok([
            'fragment' => $fragment,
            'consumed' => $scalar['consumed'],
        ]);
    }

    private static function convertArray(
        SchemaNode $node,
        SchemaIndex $index,
    ): Result<Lowered, NonEmptyList<GenerationError>> {
        $items = $node->values['items'];
        $prefix = $node->values['prefixItems'];
        if ($prefix !== []) {
            return TupleConverter::convert($prefix, $items, $index);
        }

        if ($items === null) {
            return new Err([[
                'code' => 'MISSING_ITEMS',
                'pointer' => $node->pointer,
            ]]);
        }

        $converted = SchemaConverter::descend($items, $index);
        if (!$converted->ok) {
            return $converted;
        }

        $child = $converted->data;
        $expression = PhpCode::typeCall('vec', [$child['expression']]);
        $fragment = [
            ...$child,
            'expression' => $expression,
            'doc' => "list<{$child['doc']}>",
        ];

        return new Ok(['fragment' => $fragment, 'consumed' => ['items']]);
    }
}
