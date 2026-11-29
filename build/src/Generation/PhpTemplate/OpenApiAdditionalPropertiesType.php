<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

/** @extends Type\Type<array<array-key, mixed>> */
final readonly class OpenApiAdditionalPropertiesType extends Type\Type
{
    /**
     * @param Type\TypeInterface<array<array-key, mixed>> $shape
     * @param array<array-key, true> $knownKeys
     * @param Type\TypeInterface<array<array-key, mixed>> $additional
     */
    public function __construct(
        private Type\TypeInterface $shape,
        private array $knownKeys,
        private Type\TypeInterface $additional,
    ) {}

    /** @psalm-assert-if-true array<array-key, mixed> $value */
    #[\Override]
    public function matches(mixed $value): bool {
        return (
            $this->shape->matches($value)
            && $this->additional->matches(array_diff_key(
                $value,
                $this->knownKeys,
            ))
        );
    }

    /** @return array<array-key, mixed> */
    #[\Override]
    public function assert(mixed $value): array {
        $record = $this->shape->assert($value);
        $this->additional->assert(array_diff_key($record, $this->knownKeys));
        return $record;
    }

    /** @return array<array-key, mixed> */
    #[\Override]
    public function coerce(mixed $value): array {
        $record = $this->shape->coerce($value);
        $additional = $this->additional->coerce(array_diff_key(
            $record,
            $this->knownKeys,
        ));

        return array_replace($record, $additional);
    }

    #[\Override]
    public function toString(): string {
        $shape = $this->shape->toString();
        return "object with typed additional properties ({$shape})";
    }
}
