<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests\Fixtures;

use Psl\Type;

/**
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
 * @psalm-type Constrained = array{'code': non-empty-string, 'count': int, 'ratio'?: int|float, 'maybe'?: string, ...}
 * @psalm-type V1OddNameHere = array{'with space'?: string, 'a-b'?: string, '1'?: int, ''?: bool, '@type'?: string, '$ref'?: string, '名前'?: string, '{$x}"'?: string, 'a/b~c'?: string, ...}
 * @psalm-type NullableList = list<positive-int>|null
 */
final class Endpoints
{
    /** @return array{'id': positive-int, ...}|null */
    public static function validateGetPetPathParameters(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = Type\shape([
            'id' => Type\positive_int(),
        ], true);

        return self::coerceOrNull($validator, $value);
    }

    /** @return array{'limit'?: positive-int, ...}|null */
    public static function validateGetPetQueryParameters(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = Type\shape([
            'limit' => Type\optional(Type\positive_int()),
        ], true);

        return self::coerceOrNull($validator, $value);
    }

    /** @return array{'X-Request-ID'?: non-empty-string, ...}|null */
    public static function validateGetPetRequestHeaders(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = Type\shape([
            'X-Request-ID' => Type\optional(Type\non_empty_string()),
        ], true);

        return self::coerceOrNull($validator, $value);
    }

    /** @return Pet|null */
    public static function validateGetPetResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentPetSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return array{'name': non-empty-string}|null */
    public static function validateCreatePetRequestBody(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = Type\shape([
            'name' => Type\non_empty_string(),
        ]);

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Pet|null */
    public static function validateCreatePetResponse201Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentPetSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Owner|null */
    public static function validateCreateOwnerRequestBody(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentOwnerSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Labels|null */
    public static function validateGetLabelsResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentLabelsSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return PetListAlias|null */
    public static function validateListPetsResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentPetListAliasSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Priority|null */
    public static function validateGetPriorityResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentPrioritySchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Always|null */
    public static function validateGetAvailabilityResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentAlwaysSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Scalars|null */
    public static function validateGetScalarResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentScalarsSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Toggle|null */
    public static function validateGetToggleResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentToggleSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Constrained|null */
    public static function validateGetConstrainedResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentConstrainedSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return V1OddNameHere|null */
    public static function validateGetOddPropertiesResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentV1OddNameHereSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return NullableList|null */
    public static function validateGetNullableListResponse200Body(
        mixed $value,
    ): array|bool|float|int|string|null {
        $validator = self::componentNullableListSchema();

        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /** @return Type\TypeInterface<Pet> */
    private static function componentPetSchema(): Type\TypeInterface {
        return Type\shape([
            'id' => Type\positive_int(),
            'name' => Type\non_empty_string(),
            'tag' => Type\optional(Type\string()),
            'status' => self::componentPetStatusSchema(),
            'weight' => Type\optional(Type\num()),
            'vaccinated' => Type\optional(Type\bool()),
            'nickname' => Type\optional(Type\nullable(Type\string())),
            'birthYear' => Type\optional(Type\nullable(Type\int())),
        ], true);
    }

    /** @return Type\TypeInterface<PetStatus> */
    private static function componentPetStatusSchema(): Type\TypeInterface {
        return Type\union(
            Type\literal_scalar('available'),
            Type\literal_scalar('pending'),
            Type\literal_scalar('sold'),
        );
    }

    /** @return Type\TypeInterface<Owner> */
    private static function componentOwnerSchema(): Type\TypeInterface {
        return Type\shape([
            'pets' => Type\vec(self::componentPetSchema()),
            'age' => Type\optional(Type\uint()),
            'address' => Type\shape([
                'city' => Type\string(),
                'lines' => Type\optional(Type\vec(Type\string())),
            ], true),
        ]);
    }

    /** @return Type\TypeInterface<Labels> */
    private static function componentLabelsSchema(): Type\TypeInterface {
        return Type\dict(Type\array_key(), Type\string());
    }

    /** @return Type\TypeInterface<PetList> */
    private static function componentPetListSchema(): Type\TypeInterface {
        return Type\vec(self::componentPetSchema());
    }

    /** @return Type\TypeInterface<PetListAlias> */
    private static function componentPetListAliasSchema(): Type\TypeInterface {
        return self::componentPetListSchema();
    }

    /** @return Type\TypeInterface<Priority> */
    private static function componentPrioritySchema(): Type\TypeInterface {
        return Type\union(
            Type\literal_scalar(1),
            Type\literal_scalar(2),
            Type\literal_scalar(3),
        );
    }

    /** @return Type\TypeInterface<Always> */
    private static function componentAlwaysSchema(): Type\TypeInterface {
        return Type\literal_scalar(true);
    }

    /** @return Type\TypeInterface<Scalars> */
    private static function componentScalarsSchema(): Type\TypeInterface {
        return Type\nullable(Type\union(
            Type\literal_scalar('a'),
            Type\literal_scalar(1),
            Type\literal_scalar(2.5),
            Type\literal_scalar(false),
        ));
    }

    /** @return Type\TypeInterface<Toggle> */
    private static function componentToggleSchema(): Type\TypeInterface {
        return Type\nullable(Type\union(
            Type\literal_scalar('on'),
            Type\literal_scalar('off'),
        ));
    }

    /** @return Type\TypeInterface<Constrained> */
    private static function componentConstrainedSchema(): Type\TypeInterface {
        return Type\shape([
            'code' => Type\non_empty_string(),
            'count' => Type\int(),
            'ratio' => Type\optional(Type\num()),
            'maybe' => Type\optional(Type\string()),
        ], true);
    }

    /** @return Type\TypeInterface<V1OddNameHere> */
    private static function componentV1OddNameHereSchema(): Type\TypeInterface {
        return Type\shape([
            'with space' => Type\optional(Type\string()),
            'a-b' => Type\optional(Type\string()),
            '1' => Type\optional(Type\int()),
            '' => Type\optional(Type\bool()),
            '@type' => Type\optional(Type\string()),
            '$ref' => Type\optional(Type\string()),
            '名前' => Type\optional(Type\string()),
            '{$x}"' => Type\optional(Type\string()),
            'a/b~c' => Type\optional(Type\string()),
        ], true);
    }

    /** @return Type\TypeInterface<NullableList> */
    private static function componentNullableListSchema(): Type\TypeInterface {
        return Type\nullable(Type\vec(Type\positive_int()));
    }

    /**
     * @template T
     * @param Type\TypeInterface<T> $validator
     * @return T|null
     */
    private static function coerceOrNull(
        Type\TypeInterface $validator,
        mixed $value,
    ): mixed {
        try {
            return $validator->coerce($value);
        } catch (Type\Exception\CoercionException) {
            return null;
        }
    }
}
