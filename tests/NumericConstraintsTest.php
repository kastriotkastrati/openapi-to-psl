<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Generation\PhpTemplate\OpenApiNumericConstraintsType;
use OpenApiToPsl\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\Type;

final class NumericConstraintsTest extends TestCase
{
    public function test_mixed_numeric_bounds_do_not_round_large_integers(): void {
        $numeric = Type\num();
        $large = $numeric->coerce('9007199254740993');
        $integer = Type\int();
        if (!$integer->matches($large)) {
            self::markTestSkipped('Requires 64-bit PHP integers');
        }

        $decimal = 9_007_199_254_740_992.0;
        $upper = new OpenApiNumericConstraintsType($numeric, [
            'maximum' => $decimal,
        ]);

        $lower = new OpenApiNumericConstraintsType($numeric, [
            'minimum' => $large,
        ]);

        $limit = $large - 1;
        $atUpper = $upper->assert($limit);
        $aboveUpper = Result::from(static fn() => $upper->assert($large));
        $belowLower = Result::from(static fn() => $lower->assert($decimal));
        self::assertSame($limit, $atUpper);
        self::assertFalse($aboveUpper->ok);
        self::assertFalse($belowLower->ok);
    }

    #[DataProvider('multipleOfExamples')]
    public function test_decimal_division(
        int|float $value,
        int|float $divisor,
        bool $expected,
    ): void {
        $numeric = Type\num();
        $validator = new OpenApiNumericConstraintsType($numeric, [
            'multipleOf' => $divisor,
        ]);

        $result = Result::from(static fn() => $validator->assert($value));
        self::assertSame($expected, $result->ok);
    }

    public static function multipleOfExamples(): iterable<string, List{int|float, int|float, bool}> {
        yield 'multi-digit coefficient' => [12.375, 0.125, true];
        yield 'adjacent to a valid multiple' => [
            12.374_999_999_999_998,
            0.125,
            false,
        ];

        yield 'decimal remainder' => [0.97, 0.03, false];
        yield 'smaller than divisor' => [0.003, 0.03, false];
        yield 'exponents with fractional coefficient' => [7e-7, 1.4e-7, true];
        yield 'widely separated powers' => [1e308, 1e-308, true];
        yield 'widely separated powers with remainder' => [
            1e308,
            3e-308,
            false,
        ];

        yield 'subnormal numbers' => [1e-323, 5e-324, true];
        yield 'asymmetric rounding at a power of two' => [
            2.0 ** (-24),
            5.960_464_477_539_063e-9,
            true,
        ];

        yield 'minimum native int with float divisor' => [
            PHP_INT_MIN,
            2.0,
            true,
        ];

        yield 'maximum native int with float divisor' => [
            PHP_INT_MAX,
            5.0,
            false,
        ];

        yield 'negative zero' => [-0.0, 0.1, true];
    }
}
