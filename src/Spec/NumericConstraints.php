<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Err, Ok};
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\OpenApiDialect;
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
        OpenApiDialect $dialect,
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

            if ($dialect === '3.0' && $isExclusive) {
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
}
