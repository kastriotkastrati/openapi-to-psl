<?php

declare (strict_types=1);
namespace OpenApiToPsl\Tests\Fixtures;

use Psl\Type;
/**
 * @psalm-type NamePart = array{'name': non-empty-string, ...}
 * @psalm-type Pet = array{'id': positive-int, 'name': non-empty-string, 'tag'?: string, 'status': PetStatus, 'weight'?: int|float, 'vaccinated'?: bool, 'nickname'?: string|null, 'birthYear'?: int|null, ...}
 * @psalm-type PetStatus = 'available'|'pending'|'sold'
 * @psalm-type Owner = array{'pets': list<Pet>, 'age'?: non-negative-int, 'address': array{'city': string, 'lines'?: list<string>, ...}}
 * @psalm-type Labels = array<array-key, string>
 * @psalm-type PetList = list<Pet>
 * @psalm-type PetListAlias = PetList
 * @psalm-type Priority = 1|2|3
 * @psalm-type Always = true
 * @psalm-type Scalars = 'a'|1|2.5|false|null
 * @psalm-type Toggle = 'on'|'off'|null
 * @psalm-type Constrained = array{'code': non-empty-string, 'count': int, 'ratio'?: int|float|null, 'step'?: int|float|null, 'maybe'?: string, 'codes'?: list<string>|null, 'mode'?: 'quick'|'thorough', ...}
 * @psalm-type V1OddNameHere = array{'with space'?: string, 'a-b'?: string, '1'?: int, ''?: bool, '@type'?: string, '$ref'?: string, '名前'?: string, '{$x}"'?: string, 'a/b~c'?: string, ...}
 * @psalm-type NullableList = list<positive-int>|null
 */
final class Endpoints
{
    /** @return array{'id': positive-int, ...}|null */
    public static function validateGetPetPathParameters(mixed $value): array|bool|float|int|string|null
    {
        $validator = Type\shape(['id' => Type\positive_int()], true);
        return self::coerceOrNull($validator, $value);
    }
    /** @return array{'limit'?: positive-int, 'step'?: int|float, ...}|null */
    public static function validateGetPetQueryParameters(mixed $value): array|bool|float|int|string|null
    {
        $validator = Type\shape(['limit' => Type\optional(self::withNumericConstraints(Type\positive_int(), ['maximum' => 10, 'multipleOf' => 2])), 'step' => Type\optional(self::withNumericConstraints(Type\num(), ['multipleOf' => 0.1]))], true);
        return self::coerceOrNull($validator, $value);
    }
    /** @return array{'X-Request-ID'?: non-empty-string, ...}|null */
    public static function validateGetPetRequestHeaders(mixed $value): array|bool|float|int|string|null
    {
        $validator = Type\shape(['X-Request-ID' => Type\optional(self::withLength(Type\non_empty_string(), null, 3))], true);
        return self::coerceOrNull($validator, $value);
    }
    /** @return Pet|null */
    public static function validateGetPetResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentPetSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return array{'name': non-empty-string}|null */
    public static function validateCreatePetRequestBody(mixed $value): array|bool|float|int|string|null
    {
        $validator = Type\shape(['name' => Type\non_empty_string()]);
        return self::matchOrNull($validator, $value);
    }
    /** @return Pet|null */
    public static function validateCreatePetResponse201Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentPetSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Owner|null */
    public static function validateCreateOwnerRequestBody(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentOwnerSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Labels|null */
    public static function validateGetLabelsResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentLabelsSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return PetListAlias|null */
    public static function validateListPetsResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentPetListAliasSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Priority|null */
    public static function validateGetPriorityResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentPrioritySchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Always|null */
    public static function validateGetAvailabilityResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentAlwaysSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Scalars|null */
    public static function validateGetScalarResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentScalarsSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Toggle|null */
    public static function validateGetToggleResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentToggleSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return Constrained|null */
    public static function validateGetConstrainedResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentConstrainedSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return V1OddNameHere|null */
    public static function validateGetOddPropertiesResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentV1OddNameHereSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return NullableList|null */
    public static function validateGetNullableListResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::componentNullableListSchema();
        return self::matchOrNull($validator, $value);
    }
    /** @return int|int|float|string|null */
    public static function validateComposeSchemaRequestBody(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::oneOf(Type\int(), Type\num(), Type\string());
        return self::matchOrNull($validator, $value);
    }
    /** @return int|int|float|null */
    public static function validateComposeSchemaResponse200Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = Type\union(Type\int(), Type\num(), Type\null());
        return self::matchOrNull($validator, $value);
    }
    /** @return NamePart|null */
    public static function validateComposeSchemaResponse201Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::allOf(self::allOf(self::componentNamePartSchema(), Type\shape(['id' => Type\positive_int(), 'selection' => Type\union(Type\string(), Type\int())], true)), Type\shape([], true));
        return self::matchOrNull($validator, $value);
    }
    /** @return array{'id': int}|null */
    public static function validateComposeSchemaResponse202Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::allOf(Type\shape(['id' => Type\int()]), self::componentNamePartSchema());
        return self::matchOrNull($validator, $value);
    }
    /** @return int|float|string|null */
    public static function validateComposeSchemaResponse203Body(mixed $value): array|bool|float|int|string|null
    {
        $validator = self::allOf(Type\union(Type\num(), Type\string()), Type\int());
        return self::matchOrNull($validator, $value);
    }
    /** @return Type\TypeInterface<NamePart> */
    private static function componentNamePartSchema(): Type\TypeInterface
    {
        return Type\shape(['name' => Type\non_empty_string()], true);
    }
    /** @return Type\TypeInterface<Pet> */
    private static function componentPetSchema(): Type\TypeInterface
    {
        return Type\shape(['id' => Type\positive_int(), 'name' => Type\non_empty_string(), 'tag' => Type\optional(Type\string()), 'status' => self::componentPetStatusSchema(), 'weight' => Type\optional(Type\num()), 'vaccinated' => Type\optional(Type\bool()), 'nickname' => Type\optional(Type\nullable(Type\string())), 'birthYear' => Type\optional(Type\nullable(Type\int()))], true);
    }
    /** @return Type\TypeInterface<PetStatus> */
    private static function componentPetStatusSchema(): Type\TypeInterface
    {
        return Type\union(Type\literal_scalar('available'), Type\literal_scalar('pending'), Type\literal_scalar('sold'));
    }
    /** @return Type\TypeInterface<Owner> */
    private static function componentOwnerSchema(): Type\TypeInterface
    {
        return Type\shape(['pets' => Type\vec(self::componentPetSchema()), 'age' => Type\optional(Type\uint()), 'address' => Type\shape(['city' => Type\string(), 'lines' => Type\optional(Type\vec(Type\string()))], true)]);
    }
    /** @return Type\TypeInterface<Labels> */
    private static function componentLabelsSchema(): Type\TypeInterface
    {
        return Type\dict(Type\array_key(), Type\string());
    }
    /** @return Type\TypeInterface<PetList> */
    private static function componentPetListSchema(): Type\TypeInterface
    {
        return Type\vec(self::componentPetSchema());
    }
    /** @return Type\TypeInterface<PetListAlias> */
    private static function componentPetListAliasSchema(): Type\TypeInterface
    {
        return self::componentPetListSchema();
    }
    /** @return Type\TypeInterface<Priority> */
    private static function componentPrioritySchema(): Type\TypeInterface
    {
        return Type\union(Type\literal_scalar(1), Type\literal_scalar(2), Type\literal_scalar(3));
    }
    /** @return Type\TypeInterface<Always> */
    private static function componentAlwaysSchema(): Type\TypeInterface
    {
        return Type\literal_scalar(true);
    }
    /** @return Type\TypeInterface<Scalars> */
    private static function componentScalarsSchema(): Type\TypeInterface
    {
        return Type\nullable(Type\union(Type\literal_scalar('a'), Type\literal_scalar(1), Type\literal_scalar(2.5), Type\literal_scalar(false)));
    }
    /** @return Type\TypeInterface<Toggle> */
    private static function componentToggleSchema(): Type\TypeInterface
    {
        return Type\nullable(Type\union(Type\literal_scalar('on'), Type\literal_scalar('off')));
    }
    /** @return Type\TypeInterface<Constrained> */
    private static function componentConstrainedSchema(): Type\TypeInterface
    {
        return Type\shape(['code' => self::withLength(Type\non_empty_string(), 3, 8), 'count' => self::withNumericConstraints(Type\int(), ['minimum' => 5, 'maximum' => 10, 'multipleOf' => 5]), 'ratio' => Type\optional(self::withNumericConstraints(Type\nullable(Type\num()), ['minimum' => 0, 'maximum' => 3, 'exclusiveMinimum' => 0.5, 'exclusiveMaximum' => 2.5])), 'step' => Type\optional(self::withNumericConstraints(Type\nullable(Type\num()), ['multipleOf' => 0.1])), 'maybe' => Type\optional(Type\string()), 'codes' => Type\optional(self::withLength(Type\nullable(Type\vec(self::withLength(Type\string(), null, 1))), 1, 2)), 'mode' => Type\optional(self::withLength(Type\union(Type\literal_scalar('quick'), Type\literal_scalar('thorough')), null, 5))], true);
    }
    /** @return Type\TypeInterface<V1OddNameHere> */
    private static function componentV1OddNameHereSchema(): Type\TypeInterface
    {
        return Type\shape(['with space' => Type\optional(Type\string()), 'a-b' => Type\optional(Type\string()), '1' => Type\optional(Type\int()), '' => Type\optional(Type\bool()), '@type' => Type\optional(Type\string()), '$ref' => Type\optional(Type\string()), '名前' => Type\optional(Type\string()), '{$x}"' => Type\optional(Type\string()), 'a/b~c' => Type\optional(Type\string())], true);
    }
    /** @return Type\TypeInterface<NullableList> */
    private static function componentNullableListSchema(): Type\TypeInterface
    {
        return Type\nullable(Type\vec(Type\positive_int()));
    }
    /**
     * @template T
     * @param Type\TypeInterface<T> $validator
     * @return T|null
     */
    private static function coerceOrNull(Type\TypeInterface $validator, mixed $value): mixed
    {
        try {
            $coerced = $validator->coerce($value);
        } catch (Type\Exception\CoercionException) {
            $coerced = null;
        }
        return $coerced;
    }
    /**
     * @template T
     * @param Type\TypeInterface<T> $domain
     * @param array<'minimum'|'maximum'|'exclusiveMinimum'|'exclusiveMaximum'|'multipleOf', int|float> $constraints
     * @return Type\TypeInterface<T>
     */
    private static function withNumericConstraints(Type\TypeInterface $domain, array $constraints): Type\TypeInterface
    {
        return new OpenApiNumericConstraintsType($domain, $constraints);
    }
    /**
     * @template T
     * @param Type\TypeInterface<T> $domain
     * @return Type\TypeInterface<T>
     */
    private static function withLength(Type\TypeInterface $domain, ?int $minimum, ?int $maximum): Type\TypeInterface
    {
        return new OpenApiLengthType($domain, $minimum, $maximum);
    }
    /**
     * @template T
     * @param Type\TypeInterface<T> $validator
     * @return T|null
     */
    private static function matchOrNull(Type\TypeInterface $validator, mixed $value): mixed
    {
        if (!$validator->matches($value)) {
            return null;
        }
        return $value;
    }
    /**
     * @template T
     * @param Type\TypeInterface<T> $first
     * @param Type\TypeInterface<T> $second
     * @param Type\TypeInterface<T> ...$rest
     * @return Type\TypeInterface<T>
     */
    private static function oneOf(Type\TypeInterface $first, Type\TypeInterface $second, Type\TypeInterface ...$rest): Type\TypeInterface
    {
        $domain = Type\union($first, $second, ...$rest);
        return new OpenApiCompositionType($domain, [$first, $second, ...$rest], 'oneOf');
    }
    /**
     * @template T
     * @param Type\TypeInterface<T> $first
     * @param Type\TypeInterface<mixed> ...$rest
     * @return Type\TypeInterface<T>
     */
    private static function allOf(Type\TypeInterface $first, Type\TypeInterface ...$rest): Type\TypeInterface
    {
        return new OpenApiCompositionType($first, $rest, 'allOf');
    }
}
/**
 * @internal
 * @template T
 * @template Branch
 * @extends Type\Type<T>
 */
final readonly class OpenApiCompositionType extends Type\Type
{
    /**
     * @param Type\TypeInterface<T> $domain
     * @param array<array-key, Type\TypeInterface<Branch>> $branches
     * @param 'allOf'|'oneOf' $keyword
     */
    public function __construct(private Type\TypeInterface $domain, private array $branches, private string $keyword)
    {
    }
    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool
    {
        if (!$this->domain->matches($value)) {
            return false;
        }
        $requiresAll = $this->keyword === 'allOf';
        if ($requiresAll) {
            return \Psl\Iter\all($this->branches, static fn($branch) => $branch->matches($value));
        }
        $matches = \Psl\Iter\reduce($this->branches, static function ($count, $branch) use ($value) {
            $matched = $branch->matches($value);
            return $matched ? $count + 1 : $count;
        }, 0);
        return $matches === 1;
    }
    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed
    {
        if (!$this->matches($value)) {
            throw Type\Exception\AssertException::withValue($value, $this->keyword);
        }
        return $value;
    }
    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed
    {
        if ($this->matches($value)) {
            return $value;
        }
        $converted = $this->domain->coerce($value);
        if (!$this->matches($converted)) {
            throw Type\Exception\CoercionException::withValue($value, $this->keyword);
        }
        return $converted;
    }
    #[\Override]
    public function toString(): string
    {
        return $this->keyword;
    }
}
/**
 * @internal
 * @template T
 * @extends Type\Type<T>
 */
final readonly class OpenApiLengthType extends Type\Type
{
    /**
     * @param Type\TypeInterface<T> $domain
     */
    public function __construct(private Type\TypeInterface $domain, private ?int $minimum, private ?int $maximum)
    {
    }
    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool
    {
        return $this->domain->matches($value) && $this->hasValidLength($value);
    }
    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed
    {
        $validated = $this->domain->assert($value);
        if (!$this->hasValidLength($validated)) {
            $expected = $this->toString();
            throw Type\Exception\AssertException::withValue($value, $expected);
        }
        return $validated;
    }
    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed
    {
        $coerced = $this->domain->coerce($value);
        if (!$this->hasValidLength($coerced)) {
            $expected = $this->toString();
            throw Type\Exception\CoercionException::withValue($value, $expected);
        }
        return $coerced;
    }
    #[\Override]
    public function toString(): string
    {
        $name = $this->domain->toString();
        return "length-constrained {$name}";
    }
    private function hasValidLength(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        $string = Type\string();
        $list = Type\mixed_vec();
        $length = match (true) {
            $string->matches($value) => \Psl\Str\length($value),
            $list->matches($value) => \Psl\Iter\count($value),
            default => null,
        };
        if ($length === null) {
            return false;
        }
        $aboveMinimum = $this->minimum === null || $length >= $this->minimum;
        $belowMaximum = $this->maximum === null || $length <= $this->maximum;
        return $aboveMinimum && $belowMaximum;
    }
}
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
    public function __construct(private Type\TypeInterface $domain, private array $constraints)
    {
    }
    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool
    {
        return $this->domain->matches($value) && $this->satisfiesConstraints($value);
    }
    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed
    {
        $validated = $this->domain->assert($value);
        if (!$this->satisfiesConstraints($validated)) {
            $expected = $this->toString();
            throw Type\Exception\AssertException::withValue($value, $expected);
        }
        return $validated;
    }
    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed
    {
        $coerced = $this->domain->coerce($value);
        if (!$this->satisfiesConstraints($coerced)) {
            $expected = $this->toString();
            throw Type\Exception\CoercionException::withValue($value, $expected);
        }
        return $coerced;
    }
    #[\Override]
    public function toString(): string
    {
        $name = $this->domain->toString();
        return "numeric constraints on {$name}";
    }
    private function satisfiesConstraints(mixed $value): bool
    {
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
    private static function compare(int|float $value, int|float $bound): int
    {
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
    private static function compareIntToFloat(int $integer, float $decimal): int
    {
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
    private static function isMultipleOf(int|float $value, int|float $divisor): bool
    {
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
    private static function decimalParts(int|float $value): array
    {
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
    private static function coefficientAndPower(string $number): array
    {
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
    private static function shortestDecimal(float $value): string
    {
        // Powers of two can round-trip from farther above than below.
        $bytes = \pack('E', $value);
        $fraction = \Psl\Str\Byte\slice($bytes, 1);
        $first = \Psl\Str\Byte\ord($fraction);
        $tail = \Psl\Str\Byte\slice($fraction, 1);
        $checkHigher = ($first & 0xf) === 0 && $tail === "\x00\x00\x00\x00\x00\x00";
        $numericString = Type\numeric_string();
        for ($precision = 1; $precision < 17; ++$precision) {
            // %H uses a locale-independent decimal point and uppercase exponent.
            $candidate = \sprintf('%.*H', $precision, $value);
            if ($numericString->matches($candidate) && (float) $candidate === $value) {
                return $candidate;
            }
            if ($checkHigher) {
                $higher = self::nextDecimal($candidate, $precision);
                if ($numericString->matches($higher) && (float) $higher === $value) {
                    return $higher;
                }
            }
        }
        return \sprintf('%.17H', $value);
    }
    private static function nextDecimal(string $candidate, int $precision): string
    {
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
    private static function isDivisible(string $dividend, string $divisor): bool
    {
        // Decimal long division keeps the remainder small without float division.
        $width = \Psl\Str\Byte\length($divisor);
        $reversed = \Psl\Str\Byte\reverse($divisor);
        $rightDigits = \Psl\Str\Byte\chunk($reversed);
        $digits = \Psl\Str\Byte\chunk($dividend);
        $remainder = '0';
        foreach ($digits as $digit) {
            $remainder = $remainder === '0' ? $digit : $remainder . $digit;
            $length = \Psl\Str\Byte\length($remainder);
            while ($length > $width || $length === $width && \Psl\Str\Byte\compare($remainder, $divisor) >= 0) {
                $remainder = self::subtractDigits($remainder, $rightDigits);
                $length = \Psl\Str\Byte\length($remainder);
            }
        }
        return $remainder === '0';
    }
    /** @param list<string> $rightDigits Digits from least to most significant. */
    private static function subtractDigits(string $left, array $rightDigits): string
    {
        $reversed = \Psl\Str\Byte\reverse($left);
        $leftDigits = \Psl\Str\Byte\chunk($reversed);
        $result = '';
        $borrow = 0;
        foreach ($leftDigits as $index => $digit) {
            $right = array_key_exists($index, $rightDigits) ? (int) $rightDigits[$index] : 0;
            $difference = (int) $digit - $right - $borrow;
            $borrow = $difference < 0 ? 1 : 0;
            $result .= $difference + 10 * $borrow;
        }
        $ordered = \Psl\Str\Byte\reverse($result);
        $canonical = \Psl\Str\Byte\trim_left($ordered, '0');
        return $canonical === '' ? '0' : $canonical;
    }
}
