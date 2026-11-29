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
use Psl\Vec;

type Entry = array{
    name: string,
    schema: SchemaNode|BooleanSchema,
    method: string,
    alias: string,
};
type SchemaIndex = array<string, Entry>;
type Fragment = array{
    expression: Expr,
    doc: string,
    warnings: List<GenerationWarning>,
};
type Lowered = array{fragment: Fragment, consumed: List<string>};

final class SchemaConverter
{
    private const List<string> UNSUPPORTED_KEYWORDS = [
        'not',
        'discriminator',
        'prefixItems',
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

    public static function convert(
        SchemaNode|BooleanSchema $schema,
        SchemaIndex $index,
    ): Result<Fragment, NonEmptyList<GenerationError>> {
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

            $hasTypes = $schema->values['types'] !== [];
            $hasComposition = $schema->values['compositions'] !== [];
            if (!$hasTypes && $hasComposition) {
                return new Ok(null);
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
        if ($base !== null) {
            $base = self::applyLengthBounds($schema, $base);
            $base = self::applyNumericConstraints($schema, $base);
        }

        $branches = $base === null
            ? $composed->data
            : [...$composed->data, $base['fragment']];

        if ($branches === []) {
            return new Err([[
                'code' => 'MISSING_TYPE',
                'pointer' => $schema->pointer,
            ]]);
        }

        $fragment = CompositionConverter::combine('allOf', $branches);
        $baseKeywords = $base === null ? [] : $base['consumed'];
        $groupKeywords = Vec\map($groups, static fn($it) => $it['keyword']);
        $consumed = Vec\concat($baseKeywords, $groupKeywords);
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

    private static function applyLengthBounds(
        SchemaNode $schema,
        Lowered $base,
    ): Lowered {
        $values = $schema->values;
        $types = $values['types'];
        $isString = Iter\contains($types, 'string');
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
        $types = $schema->values['types'];
        $isNumeric =
            Iter\contains($types, 'integer') || Iter\contains($types, 'number');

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
