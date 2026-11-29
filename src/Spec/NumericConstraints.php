<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Err, Ok};
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\OpenApiDialect;
use Psl\Str\Byte;
use Psl\Type;

type NumericKeyword = 'minimum'|'maximum'|'exclusiveMinimum'|'exclusiveMaximum'|'multipleOf';
type NumericLimits = array<NumericKeyword, int|float>;

final class NumericConstraints
{
    public const List<NumericKeyword> KEYWORDS = [
        'minimum',
        'maximum',
        'exclusiveMinimum',
        'exclusiveMaximum',
        'multipleOf',
    ];

    public static function parse(
        array<ArrayKey, mixed> $fields,
        string $pointer,
        array{dialect: OpenApiDialect, yamlInteger: bool} $context,
    ): Result<NumericLimits, NonEmptyList<GenerationError>> {
        $numeric = Type\num();
        $boolean = Type\bool();
        $limits = [];
        $errors = [];
        foreach (self::KEYWORDS as $keyword) {
            if (!array_key_exists($keyword, $fields)) {
                continue;
            }

            $field = JsonPointer::append($pointer, $keyword);
            $isExclusive =
                $keyword === 'exclusiveMinimum'
                || $keyword === 'exclusiveMaximum';

            if ($context['dialect'] === '3.0' && $isExclusive) {
                $companion = $keyword === 'exclusiveMinimum'
                    ? 'minimum'
                    : 'maximum';

                if (!$boolean->matches($fields[$keyword])) {
                    $errors[] = [
                        'code' => 'INVALID_SCHEMA',
                        'pointer' => $field,
                        'reason' => 'expected a boolean in OpenAPI 3.0',
                    ];

                    continue;
                }

                if (!array_key_exists($companion, $fields)) {
                    $errors[] = [
                        'code' => 'INVALID_SCHEMA',
                        'pointer' => $field,
                        'reason' => "`{$keyword}` requires `{$companion}` in OpenAPI 3.0",
                    ];

                    continue;
                }

                // Inclusive bounds are parsed before the flags that qualify them.
                if (
                    $fields[$keyword] && array_key_exists($companion, $limits)
                ) {
                    $limits[$keyword] = $limits[$companion];
                }

                continue;
            }

            $isDivisor = $keyword === 'multipleOf';
            if (
                $context['yamlInteger']
                && !$isDivisor
                && Type\string()->matches($fields[$keyword])
            ) {
                $outsideDomain = self::outsideIntegerDomain($fields[$keyword]);
                if ($outsideDomain !== null) {
                    $limits[$keyword] = $outsideDomain;
                    continue;
                }
            }

            if (
                !$numeric->matches($fields[$keyword])
                || !is_finite($fields[$keyword])
                || $isDivisor && $fields[$keyword] <= 0
            ) {
                $reason = $isDivisor
                    ? 'expected a positive finite number'
                    : 'expected a finite number';

                $errors[] = [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => $field,
                    'reason' => $reason,
                ];

                continue;
            }

            $limits[$keyword] = $fields[$keyword];
        }

        return $errors === [] ? new Ok($limits) : new Err($errors);
    }

    private static function outsideIntegerDomain(string $decimal): ?float {
        // Symfony YAML represents oversized integer scalars as decimal strings.
        if (preg_match('/^-?[1-9][0-9]*$/D', $decimal) !== 1) {
            return null;
        }

        $negative = Byte\starts_with($decimal, '-');
        $digits = $negative ? Byte\strip_prefix($decimal, '-') : $decimal;
        $positiveLimit = (string) PHP_INT_MAX;
        $negativeLimit = Byte\strip_prefix((string) PHP_INT_MIN, '-');
        $limit = $negative ? $negativeLimit : $positiveLimit;
        $width = Byte\length($digits) <=> Byte\length($limit);
        if ($width < 0 || $width === 0 && Byte\compare($digits, $limit) <= 0) {
            return null;
        }

        // Every value accepted by the PHP integer validator lies between these sentinels.
        $minimum = (float) PHP_INT_MIN;
        return $negative ? $minimum * 2.0 : -$minimum;
    }
}
