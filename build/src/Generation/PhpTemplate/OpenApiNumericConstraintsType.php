<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

/**
 * @internal
 * @template T
 * @extends Type\Type<T>
 */
final readonly class OpenApiNumericConstraintsType extends Type\Type
{
    /**
     * @param Type\TypeInterface<T> $domain
     * @param array<'minimum'|'maximum'|'exclusiveMinimum'|'exclusiveMaximum'|'multipleOf', int|float> $constraints
     */
    public function __construct(
        private Type\TypeInterface $domain,
        private array $constraints,
    ) {}

    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool {
        return (
            $this->domain->matches($value)
            && $this->satisfiesConstraints($value)
        );
    }

    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed {
        $validated = $this->domain->assert($value);
        if (!$this->satisfiesConstraints($validated)) {
            $expected = $this->toString();
            throw Type\Exception\AssertException::withValue($value, $expected);
        }

        return $validated;
    }

    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed {
        $coerced = $this->domain->coerce($value);
        if (!$this->satisfiesConstraints($coerced)) {
            $expected = $this->toString();
            throw Type\Exception\CoercionException::withValue(
                $value,
                $expected,
            );
        }

        return $coerced;
    }

    #[\Override]
    public function toString(): string {
        $name = $this->domain->toString();
        return "numeric constraints on {$name}";
    }

    private function satisfiesConstraints(mixed $value): bool {
        if ($value === null) {
            return true;
        }

        $numeric = Type\num();
        if (!$numeric->matches($value) || !\is_finite($value)) {
            return false;
        }

        foreach ($this->constraints as $keyword => $bound) {
            if ($keyword === 'multipleOf') {
                if (!self::isMultipleOf($value, $bound)) {
                    return false;
                }

                continue;
            }

            $order = self::compare($value, $bound);
            $matches = match ($keyword) {
                'minimum' => $order >= 0,
                'maximum' => $order <= 0,
                'exclusiveMinimum' => $order > 0,
                'exclusiveMaximum' => $order < 0,
            };

            if (!$matches) {
                return false;
            }
        }

        return true;
    }

    private static function compare(int|float $value, int|float $bound): int {
        $integer = Type\int();
        $decimal = Type\float();
        if ($integer->matches($value) && $decimal->matches($bound)) {
            return self::compareIntToFloat($value, $bound);
        }

        if ($decimal->matches($value) && $integer->matches($bound)) {
            $order = self::compareIntToFloat($bound, $value);
            return -$order;
        }

        return $value <=> $bound;
    }

    private static function compareIntToFloat(
        int $integer,
        float $decimal,
    ): int {
        // Promoting a large integer to float can round it onto the bound.
        $intMin = (float) \PHP_INT_MIN;
        if ($decimal < $intMin) {
            return 1;
        }

        if ($decimal >= -$intMin) {
            return -1;
        }

        $whole = (int) $decimal;
        $order = $integer <=> $whole;
        if ($order !== 0) {
            return $order;
        }

        return (float) $whole <=> $decimal;
    }

    private static function isMultipleOf(
        int|float $value,
        int|float $divisor,
    ): bool {
        if ($divisor <= 0 || !\is_finite($divisor)) {
            return false;
        }

        $integer = Type\int();
        if ($integer->matches($value) && $integer->matches($divisor)) {
            return $value % $divisor === 0;
        }

        if ($value === 0 || $value === 0.0) {
            return true;
        }

        [$digits, $power] = self::decimalParts($value);
        [$factor, $factorPower] = self::decimalParts($divisor);
        $padding = $power - $factorPower;
        if ($padding < 0) {
            // The coefficient has no trailing zero to cancel the denominator's power of ten.
            return false;
        }

        $zeros = \Psl\Str\repeat('0', $padding);
        $dividend = $digits . $zeros;
        return self::isDivisible($dividend, $factor);
    }

    /** @return array{string, int} Unsigned coefficient and power of ten. */
    private static function decimalParts(int|float $value): array {
        $integer = Type\int();
        if ($integer->matches($value)) {
            $number = (string) $value;
            $unsigned = \Psl\Str\Byte\strip_prefix($number, '-');
            return self::coefficientAndPower($unsigned);
        }

        $magnitude = \abs($value);
        $number = self::shortestDecimal($magnitude);
        return self::coefficientAndPower($number);
    }

    /** @return array{string, int} */
    private static function coefficientAndPower(string $number): array {
        $beforeExponent = \Psl\Str\Byte\before($number, 'E');
        $afterExponent = \Psl\Str\Byte\after($number, 'E');
        $mantissa = $beforeExponent === null ? $number : $beforeExponent;
        $fraction = \Psl\Str\Byte\after($mantissa, '.');
        $places = $fraction === null ? 0 : \Psl\Str\Byte\length($fraction);
        $digits = \Psl\Str\Byte\replace($mantissa, '.', '');
        $significant = \Psl\Str\Byte\trim_left($digits, '0');
        $coefficient = \Psl\Str\Byte\trim_right($significant, '0');
        $width = \Psl\Str\Byte\length($significant);
        $coefficientWidth = \Psl\Str\Byte\length($coefficient);
        $power = (int) $afterExponent - $places + $width - $coefficientWidth;
        return [$coefficient, $power];
    }

    private static function shortestDecimal(float $value): string {
        // Powers of two can round-trip from farther above than below.
        $bytes = \pack('E', $value);
        $fraction = \Psl\Str\Byte\slice($bytes, 1);
        $first = \Psl\Str\Byte\ord($fraction);
        $tail = \Psl\Str\Byte\slice($fraction, 1);
        $checkHigher = ($first & 0x0f) === 0 && $tail === "\0\0\0\0\0\0";
        $numericString = Type\numeric_string();
        for ($precision = 1; $precision < 17; ++$precision) {
            // %H uses a locale-independent decimal point and uppercase exponent.
            $candidate = \sprintf('%.*H', $precision, $value);
            if (
                $numericString->matches($candidate)
                && (float) $candidate === $value
            ) {
                return $candidate;
            }

            if ($checkHigher) {
                $higher = self::nextDecimal($candidate, $precision);
                if (
                    $numericString->matches($higher)
                    && (float) $higher === $value
                ) {
                    return $higher;
                }
            }
        }

        return \sprintf('%.17H', $value);
    }

    private static function nextDecimal(
        string $candidate,
        int $precision,
    ): string {
        [$coefficient, $power] = self::coefficientAndPower($candidate);
        $width = \Psl\Str\Byte\length($coefficient);
        $padding = \max(0, $precision - $width);
        $zeros = \Psl\Str\repeat('0', $padding);
        $digits = $coefficient . $zeros;
        $head = \Psl\Str\Byte\trim_right($digits, '9');
        $headWidth = \Psl\Str\Byte\length($head);
        $suffix = \Psl\Str\Byte\strip_prefix($digits, $head);
        $carriedZeros = \Psl\Str\Byte\replace($suffix, '9', '0');
        $exponent = $power - $padding;
        if ($headWidth === 0) {
            return "1{$carriedZeros}E{$exponent}";
        }

        $last = \Psl\Str\Byte\slice($head, -1);
        $next = (int) $last + 1;
        $prefix = \Psl\Str\Byte\slice($head, 0, $headWidth - 1);
        return "{$prefix}{$next}{$carriedZeros}E{$exponent}";
    }

    private static function isDivisible(
        string $dividend,
        string $divisor,
    ): bool {
        // Decimal long division keeps the remainder small without float division.
        $width = \Psl\Str\Byte\length($divisor);
        $reversed = \Psl\Str\Byte\reverse($divisor);
        $rightDigits = \Psl\Str\Byte\chunk($reversed);
        $digits = \Psl\Str\Byte\chunk($dividend);
        $remainder = '0';
        foreach ($digits as $digit) {
            $remainder = $remainder === '0' ? $digit : $remainder . $digit;
            $length = \Psl\Str\Byte\length($remainder);
            while (
                $length > $width
                || $length === $width
                && \Psl\Str\Byte\compare($remainder, $divisor) >= 0
            ) {
                $remainder = self::subtractDigits($remainder, $rightDigits);
                $length = \Psl\Str\Byte\length($remainder);
            }
        }

        return $remainder === '0';
    }

    /** @param list<string> $rightDigits Digits from least to most significant. */
    private static function subtractDigits(
        string $left,
        array $rightDigits,
    ): string {
        $reversed = \Psl\Str\Byte\reverse($left);
        $leftDigits = \Psl\Str\Byte\chunk($reversed);
        $result = '';
        $borrow = 0;
        foreach ($leftDigits as $index => $digit) {
            $right = array_key_exists($index, $rightDigits)
                ? (int) $rightDigits[$index]
                : 0;

            $difference = (int) $digit - $right - $borrow;
            $borrow = $difference < 0 ? 1 : 0;
            $result .= $difference + (10 * $borrow);
        }

        $ordered = \Psl\Str\Byte\reverse($result);
        $canonical = \Psl\Str\Byte\trim_left($ordered, '0');
        return $canonical === '' ? '0' : $canonical;
    }
}
