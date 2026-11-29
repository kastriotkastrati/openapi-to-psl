<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok};
use type OpenApiToPsl\{GenerationError, GenerationWarning, Result};
use OpenApiToPsl\Spec\{
    BooleanSchema,
    JsonPointer,
    NumericConstraints,
    SchemaNode
};
use PhpParser\BuilderHelpers;
use PhpParser\Node\Expr;
use Psl\Iter;
use Psl\Str\Byte;
use Psl\Type;
use Psl\Vec;

type Entry = array{
    name: string,
    schema: SchemaNode|BooleanSchema,
    method: string,
    alias: string,
};
type SchemaIndex = array{
    entries: array<string, Entry>,
    descended: bool,
    deferredDocs: array<string, string>,
};
type Fragment = array{
    expression: Expr,
    doc: string,
    warnings: List<GenerationWarning>,
};
type Lowered = array{fragment: Fragment, consumed: List<string>};

final class SchemaConverter
{
    private const List<string> DIRECTIONAL_ANNOTATIONS = [
        'readOnly',
        'writeOnly',
    ];
    private const List<string> ANNOTATIONS = [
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

    public static function descend(
        SchemaNode|BooleanSchema $schema,
        SchemaIndex $index,
    ): Result<Fragment, NonEmptyList<GenerationError>> {
        return self::convert($schema, [...$index, 'descended' => true]);
    }

    public static function convert(
        SchemaNode|BooleanSchema $schema,
        SchemaIndex $index,
    ): Result<Fragment, NonEmptyList<GenerationError>> {
        if ($schema instanceof BooleanSchema) {
            $fragment = $schema->value ? self::anyJson() : self::rejectAll();
            return new Ok($fragment);
        }

        $negated = $schema->values['not'];
        $negation = $negated === null
            ? new Ok(null)
            : self::lowerNot($negated, $index);

        if (!$negation->ok) {
            return $negation;
        }

        $constant = self::lowerConst($schema);
        $lowered = (static function () use (
            $schema,
            $index,
            $constant,
            $negated,
        ) {
            $ref = $schema->values['ref'];
            if ($ref !== null) {
                return RefConverter::convert($schema, $ref, $index);
            }

            $enum = $schema->values['enum'];
            if ($enum !== null && $constant === null) {
                return EnumConverter::convert($schema, $enum);
            }

            $hasType = Iter\contains($schema->keywords, 'type');
            $hasComposition = $schema->values['compositions'] !== [];
            $hasObjectKeywords = Iter\any(
                $schema->keywords,
                static fn($keyword) => Iter\contains(
                    ['properties', 'required', 'additionalProperties'],
                    $keyword,
                ),
            );

            if (!$hasType && $hasObjectKeywords) {
                $object = ObjectConverter::convert($schema, $index);
                if (!$object->ok) {
                    return $object;
                }

                $shape = $object->data['fragment'];
                $nonObject = PhpCode::typeCall('nullable', [PhpCode::typeCall('union', [
                    PhpCode::typeCall('scalar', []),
                    PhpCode::typeCall('mixed_vec', []),
                ])]);

                // Object keywords only apply to objects when no type is declared.
                $fragment = [
                    ...$shape,
                    'expression' => PhpCode::typeCall('union', [
                        $shape['expression'],
                        $nonObject,
                    ]),
                    'doc' => self::anyJson()['doc'],
                ];

                return new Ok([
                    'fragment' => $fragment,
                    'consumed' => $object->data['consumed'],
                ]);
            }

            if (
                !$hasType
                && $constant === null
                && (
                    $schema->values['minLength'] !== null
                    || $schema->values['maxLength'] !== null
                )
            ) {
                $bounded = PhpCode::selfCall('withLength', [
                    PhpCode::typeCall('string', []),
                    $schema->values['minLength'],
                    $schema->values['maxLength'],
                ]);

                $nonStrings = Vec\map(
                    ['mixed_dict', 'bool', 'num', 'null'],
                    static fn($type) => PhpCode::typeCall($type, []),
                );

                $fragment = self::anyJson();
                $fragment['expression'] = PhpCode::typeCall('union', [
                    $bounded,
                    ...$nonStrings,
                ]);

                return new Ok([
                    'fragment' => $fragment,
                    'consumed' => ['minLength', 'maxLength'],
                ]);
            }

            if (
                !$hasType
                && ($hasComposition || $constant !== null || $negated !== null)
            ) {
                return new Ok(null);
            }

            $isUnconstrained = Iter\all(
                $schema->keywords,
                static fn($keyword) => (
                    self::isAnnotation($keyword)
                    || $keyword === 'nullable'
                    || Iter\contains(self::DIRECTIONAL_ANNOTATIONS, $keyword)
                ),
            );

            if ($isUnconstrained) {
                return new Ok([
                    'fragment' => self::anyJson(),
                    'consumed' => [],
                ]);
            }

            return TypeConverter::convert($schema, $index);
        })();

        if (!$lowered->ok) {
            return $lowered;
        }

        $groups = $schema->values['compositions'];
        $results = Vec\map($groups, static fn($group) => CompositionConverter::convert(
            $group,
            $index,
        ));

        $composed = Diagnostics::collect($results);
        if (!$composed->ok) {
            return $composed;
        }

        $base = $lowered->data;
        $boundsDomain = $base === null ? $constant : $base;
        $bounded = (static function () use ($schema, $boundsDomain) {
            if ($boundsDomain === null) {
                return null;
            }

            $withLength = self::applyLengthBounds($schema, $boundsDomain);
            return self::applyNumericConstraints($schema, $withLength);
        })();

        $extraConst = $base === null ? null : $constant;
        $parts = Vec\filter_nulls([$extraConst, $bounded]);
        $fragments = Vec\map($parts, static fn($it) => $it['fragment']);
        $branches = $constant === null
            ? [...$composed->data, ...$fragments]
            : [...$fragments, ...$composed->data];

        if ($negation->data !== null) {
            $branches[] = $negation->data;
        }

        if ($branches === []) {
            return new Err([[
                'code' => 'MISSING_TYPE',
                'pointer' => $schema->pointer,
            ]]);
        }

        $fragment = CompositionConverter::combine('allOf', $branches);
        $baseKeywords = Vec\flat_map($parts, static fn($it) => $it['consumed']);
        $groupKeywords = Vec\map($groups, static fn($it) => $it['keyword']);
        $notKeywords = $negated === null ? [] : ['not'];
        $consumed = Vec\concat($baseKeywords, $groupKeywords, $notKeywords);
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

    private static function lowerNot(
        SchemaNode|BooleanSchema $schema,
        SchemaIndex $index,
    ): Result<Fragment, NonEmptyList<GenerationError>> {
        $pattern = $schema instanceof SchemaNode
            ? $schema->values['pattern']
            : null;

        $onlyPattern =
            $schema instanceof SchemaNode
            && Iter\all(
                $schema->keywords,
                static fn($keyword) => $keyword === 'pattern'
                || self::isAnnotation($keyword),
            );

        $factory = new \PhpParser\BuilderFactory();
        $fragment = self::anyJson();
        if ($pattern !== null && $onlyPattern) {
            $delimiter = Iter\first(Vec\filter(
                ['~', '#', '%', '!', '/'],
                static fn($it) => !Byte\contains($pattern, $it),
            ));

            if ($delimiter !== null) {
                $regex = "{$delimiter}{$pattern}{$delimiter}u";
                // PCRE reports incompatible patterns with a warning and returns false.
                set_error_handler(static fn() => true);
                try {
                    $valid = preg_match($regex, '') !== false;
                } finally {
                    restore_error_handler();
                }

                if ($valid) {
                    $fragment['expression'] = $factory->new('OpenApiNotType', [
                        $regex,
                    ]);

                    return new Ok($fragment);
                }
            }

            return new Err([[
                'code' => 'INVALID_SCHEMA',
                'pointer' => JsonPointer::append($schema->pointer, 'pattern'),
                'reason' => 'pattern cannot be evaluated by PHP PCRE',
            ]]);
        }

        $child = self::convert($schema, $index);
        if (!$child->ok) {
            return $child;
        }

        if ($child->data['warnings'] !== []) {
            return new Err([[
                'code' => 'INVALID_SCHEMA',
                'pointer' => $schema->pointer,
                'reason' => 'negating this schema requires support for every constraint',
            ]]);
        }

        $fragment['expression'] = $factory->new('OpenApiNotType', [
            $child->data['expression'],
        ]);

        return new Ok($fragment);
    }

    private static function rejectAll(): Fragment {
        $yes = PhpCode::typeCall('literal_scalar', [true]);
        $no = PhpCode::typeCall('literal_scalar', [false]);
        $expression = PhpCode::typeCall('intersection', [$yes, $no]);
        return PhpCode::fragment($expression, 'never');
    }

    private static function anyJson(): Fragment {
        $dictionary = PhpCode::typeCall('mixed_dict', []);
        $scalar = PhpCode::typeCall('scalar', []);
        $union = PhpCode::typeCall('union', [$dictionary, $scalar]);
        $fragment = PhpCode::fragment(
            $union,
            'array<array-key, mixed>|bool|float|int|string',
        );

        return PhpCode::nullable($fragment);
    }

    private static function lowerConst(SchemaNode $schema): ?Lowered {
        $values = $schema->values;
        if (!array_key_exists('const', $values)) {
            return null;
        }

        $value = $values['const'];
        $enum = $values['enum'];
        $consumed = $enum === null ? ['const'] : ['const', 'enum'];
        $fragment = (static function () use ($value, $enum) {
            $excludedByEnum = $enum !== null && !Iter\contains($enum, $value);
            if ($excludedByEnum) {
                return self::rejectAll();
            }

            if ($value === null) {
                return PhpCode::fragment(PhpCode::typeCall('null', []), 'null');
            }

            $expression = PhpCode::typeCall('literal_scalar', [$value]);
            $isUnsafeText =
                Type\string()->matches($value)
                && !PhpCode::isDocblockSafe($value);

            $doc = $isUnsafeText ? 'string' : PhpCode::literalDoc($value);
            return PhpCode::fragment($expression, $doc);
        })();

        return ['fragment' => $fragment, 'consumed' => $consumed];
    }

    private static function applyLengthBounds(
        SchemaNode $schema,
        Lowered $base,
    ): Lowered {
        $values = $schema->values;
        $types = $values['types'];
        $isUntypedString =
            $types === []
            && array_key_exists('const', $values)
            && Type\string()->matches($values['const']);

        $isString = $isUntypedString || Iter\contains($types, 'string');
        $isArray = Iter\contains($types, 'array');
        if (!$isString && !$isArray) {
            return $base;
        }

        $minKey = $isString ? 'minLength' : 'minItems';
        $maxKey = $isString ? 'maxLength' : 'maxItems';
        $min = $isString ? $values['minLength'] : $values['minItems'];
        $max = $isString ? $values['maxLength'] : $values['maxItems'];
        $consumed = $base['consumed'];
        $alreadyChecked = Iter\contains($consumed, $minKey);
        if ($min !== null && !$alreadyChecked) {
            $consumed[] = $minKey;
        }

        if ($min === 0 || $alreadyChecked) {
            $min = null;
        }

        if ($max !== null) {
            $consumed[] = $maxKey;
        }

        $fragment = $base['fragment'];
        if ($min !== null || $max !== null) {
            $expression = PhpCode::selfCall('withLength', [
                $fragment['expression'],
                $min,
                $max,
            ]);

            $fragment['expression'] = $expression;
        }

        return ['fragment' => $fragment, 'consumed' => $consumed];
    }

    private static function applyNumericConstraints(
        SchemaNode $schema,
        Lowered $base,
    ): Lowered {
        $values = $schema->values;
        $types = $values['types'];
        $isUntypedNumber =
            $types === []
            && array_key_exists('const', $values)
            && Type\num()->matches($values['const']);

        $isNumeric =
            $isUntypedNumber
            || Iter\contains($types, 'integer')
            || Iter\contains($types, 'number');

        if (!$isNumeric) {
            return $base;
        }

        $constraints = $schema->values['numericConstraints'];
        $keywords = Vec\filter(
            $schema->keywords,
            static fn($it) => Iter\contains(NumericConstraints::KEYWORDS, $it),
        );

        $consumed = Vec\concat($base['consumed'], $keywords);
        $minimumChecked = Iter\contains($base['consumed'], 'minimum');
        if ($minimumChecked) {
            unset($constraints['minimum']);
        }

        $fragment = $base['fragment'];
        if ($constraints !== []) {
            $limits = BuilderHelpers::normalizeValue($constraints);
            $expression = PhpCode::selfCall('withNumericConstraints', [
                $fragment['expression'],
                $limits,
            ]);

            $fragment['expression'] = $expression;
        }

        return ['fragment' => $fragment, 'consumed' => $consumed];
    }

    public static function isAnnotation(string $keyword): bool {
        return (
            Iter\contains(self::ANNOTATIONS, $keyword)
            || Byte\starts_with($keyword, 'x-')
        );
    }
}
