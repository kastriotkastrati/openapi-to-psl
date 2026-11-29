<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

/**
 * A recursive child is validated by its factory even when PHPDoc can only
 * describe the child's outer JSON domain.
 *
 * @internal
 * @template T
 * @extends Type\Type<T>
 */
final readonly class OpenApiDeferredType extends Type\Type
{
    private const int MAX_INPUT_DEPTH = 128;

    /** @param \Closure(): Type\TypeInterface<T> $factory */
    public function __construct(private \Closure $factory) {}

    /**
     * Reject cyclic or excessively deep PHP input before PSL can revisit it
     * through a recursive schema. Iterators can hide further recursive input,
     * so recursive validators require materialized containers.
     */
    public static function hasFiniteInput(mixed $value): bool {
        return self::hasBoundedDepth($value, self::MAX_INPUT_DEPTH);
    }

    private static function hasBoundedDepth(
        mixed $value,
        int $remaining,
    ): bool {
        if ($value instanceof \Traversable) {
            return false;
        }

        if ($value instanceof \stdClass) {
            return self::hasBoundedDepth(
                get_mangled_object_vars($value),
                $remaining,
            );
        }

        if (!is_array($value)) {
            return true;
        }

        return $remaining > 0
        && array_all($value, static fn($child) => self::hasBoundedDepth(
            $child,
            $remaining - 1,
        ));
    }

    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool {
        return ($this->factory)()->matches($value);
    }

    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed {
        return ($this->factory)()->assert($value);
    }

    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed {
        return ($this->factory)()->coerce($value);
    }

    #[\Override]
    public function toString(): string {
        return 'recursive schema';
    }
}
