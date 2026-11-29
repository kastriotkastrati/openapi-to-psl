<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

final class EndpointHelpers
{
    /**
     * @template T
     * @param Type\TypeInterface<T> $validator
     * @return T|null
     */
    public static function matchOrNull(
        Type\TypeInterface $validator,
        mixed $value,
    ): mixed {
        if (!$validator->matches($value)) {
            return null;
        }

        return $value;
    }

    /**
     * @template T
     * @param Type\TypeInterface<T> $validator
     * @return T|null
     */
    public static function coerceOrNull(
        Type\TypeInterface $validator,
        mixed $value,
    ): mixed {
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
    public static function withLength(
        Type\TypeInterface $domain,
        ?int $minimum,
        ?int $maximum,
    ): Type\TypeInterface {
        return new OpenApiLengthType($domain, $minimum, $maximum);
    }

    /**
     * @template T
     * @param Type\TypeInterface<T> $domain
     * @param array<'minimum'|'maximum'|'exclusiveMinimum'|'exclusiveMaximum'|'multipleOf', int|float> $constraints
     * @return Type\TypeInterface<T>
     */
    public static function withNumericConstraints(
        Type\TypeInterface $domain,
        array $constraints,
    ): Type\TypeInterface {
        return new OpenApiNumericConstraintsType($domain, $constraints);
    }

    /**
     * @template T
     * @param non-empty-list<Type\TypeInterface<T>> $positions
     * @param 'closed'|'repeat-last' $tailMode
     * @return Type\TypeInterface<list<T>>
     */
    public static function tuple(
        array $positions,
        string $tailMode,
    ): Type\TypeInterface {
        $tail = match ($tailMode) {
            'closed' => null,
            'repeat-last' => \Psl\Iter\last($positions),
        };

        return new OpenApiTupleType($positions, $tail);
    }

    /**
     * @template T
     * @param Type\TypeInterface<T> $first
     * @param Type\TypeInterface<T> $second
     * @param Type\TypeInterface<T> ...$rest
     * @return Type\TypeInterface<T>
     */
    public static function oneOf(
        Type\TypeInterface $first,
        Type\TypeInterface $second,
        Type\TypeInterface ...$rest,
    ): Type\TypeInterface {
        $domain = Type\union($first, $second, ...$rest);
        return new OpenApiCompositionType(
            $domain,
            [$first, $second, ...$rest],
            'oneOf',
        );
    }

    /**
     * @template T
     * @param Type\TypeInterface<T> $first
     * @param Type\TypeInterface<mixed> ...$rest
     * @return Type\TypeInterface<T>
     */
    public static function allOf(
        Type\TypeInterface $first,
        Type\TypeInterface ...$rest,
    ): Type\TypeInterface {
        return new OpenApiCompositionType($first, $rest, 'allOf');
    }
}
