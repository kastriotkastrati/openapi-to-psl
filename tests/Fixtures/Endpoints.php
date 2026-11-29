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
 * @psalm-type Constrained = array{'code': non-empty-string, 'count': int, 'ratio'?: int|float, 'maybe'?: string, 'codes'?: list<string>|null, 'mode'?: 'quick'|'thorough', ...}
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
    /** @return array{'limit'?: positive-int, ...}|null */
    public static function validateGetPetQueryParameters(mixed $value): array|bool|float|int|string|null
    {
        $validator = Type\shape(['limit' => Type\optional(Type\positive_int())], true);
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
        return Type\shape(['code' => self::withLength(Type\non_empty_string(), 3, 8), 'count' => Type\int(), 'ratio' => Type\optional(Type\num()), 'maybe' => Type\optional(Type\string()), 'codes' => Type\optional(self::withLength(Type\nullable(Type\vec(self::withLength(Type\string(), null, 1))), 1, 2)), 'mode' => Type\optional(self::withLength(Type\union(Type\literal_scalar('quick'), Type\literal_scalar('thorough')), null, 5))], true);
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
