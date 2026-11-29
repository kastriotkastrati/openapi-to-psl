<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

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
    public function __construct(
        private Type\TypeInterface $domain,
        private ?int $minimum,
        private ?int $maximum,
    ) {}

    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool {
        return $this->domain->matches($value) && $this->hasValidLength($value);
    }

    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed {
        $validated = $this->domain->assert($value);
        if (!$this->hasValidLength($validated)) {
            $expected = $this->toString();
            throw Type\Exception\AssertException::withValue($value, $expected);
        }

        return $validated;
    }

    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed {
        $coerced = $this->domain->coerce($value);
        if (!$this->hasValidLength($coerced)) {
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
        return "length-constrained {$name}";
    }

    private function hasValidLength(mixed $value): bool {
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
