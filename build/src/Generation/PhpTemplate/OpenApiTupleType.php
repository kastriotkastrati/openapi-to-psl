<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

/**
 * @internal
 * @template T
 * @extends Type\Type<list<T>>
 */
final readonly class OpenApiTupleType extends Type\Type
{
    /**
     * @param non-empty-list<Type\TypeInterface<T>> $positions
     * @param Type\TypeInterface<T>|null $tail
     */
    public function __construct(
        private array $positions,
        private ?Type\TypeInterface $tail,
    ) {}

    /** @psalm-assert-if-true list<T> $value */
    #[\Override]
    public function matches(mixed $value): bool {
        if (!Type\mixed_vec()->matches($value)) {
            return false;
        }

        $invalid = \Psl\Iter\search_with_keys_opt($value, function (
            $index,
            $item,
        ) {
            $validator = $this->typeAt($index);
            return $validator === null || !$validator->matches($item);
        });

        return $invalid->isNone();
    }

    /** @return list<T> */
    #[\Override]
    public function assert(mixed $value): array {
        $items = Type\mixed_vec()->assert($value);
        return \Psl\Vec\map_with_key($items, function ($index, $item) {
            $validator = $this->typeAt($index);
            if ($validator === null) {
                throw Type\Exception\AssertException::withValue(
                    $item,
                    $this->toString(),
                );
            }

            return $validator->assert($item);
        });
    }

    /** @return list<T> */
    #[\Override]
    public function coerce(mixed $value): array {
        if (!Type\mixed_vec()->matches($value)) {
            throw Type\Exception\CoercionException::withValue(
                $value,
                $this->toString(),
            );
        }

        return \Psl\Vec\map_with_key($value, function ($index, $item) {
            $validator = $this->typeAt($index);
            if ($validator === null) {
                throw Type\Exception\CoercionException::withValue(
                    $item,
                    $this->toString(),
                );
            }

            return $validator->coerce($item);
        });
    }

    #[\Override]
    public function toString(): string {
        return 'list with positional items';
    }

    /**
     * @param non-negative-int $index
     * @return Type\TypeInterface<T>|null
     */
    private function typeAt(int $index): ?Type\TypeInterface {
        return array_key_exists($index, $this->positions)
            ? $this->positions[$index]
            : $this->tail;
    }
}
