<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

/** @extends Type\Type<mixed> */
final readonly class OpenApiNotType extends Type\Type
{
    public function __construct(private Type\TypeInterface|string $excluded) {}

    #[\Override]
    public function matches(mixed $value): bool {
        if (is_string($this->excluded)) {
            return (
                is_string($value)
                && preg_match($this->excluded, $value) === 0
            );
        }

        return !$this->excluded->matches($value);
    }

    #[\Override]
    public function assert(mixed $value): mixed {
        if (!$this->matches($value)) {
            throw Type\Exception\AssertException::withValue(
                $value,
                $this->toString(),
            );
        }

        return $value;
    }

    #[\Override]
    public function coerce(mixed $value): mixed {
        if (!$this->matches($value)) {
            throw Type\Exception\CoercionException::withValue(
                $value,
                $this->toString(),
            );
        }

        return $value;
    }

    #[\Override]
    public function toString(): string {
        $description = is_string($this->excluded)
            ? $this->excluded
            : $this->excluded->toString();

        return "not matching {$description}";
    }
}
