<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation\PhpTemplate;

use Psl\Type;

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
    public function __construct(
        private Type\TypeInterface $domain,
        private array $branches,
        private string $keyword,
    ) {}

    /** @psalm-assert-if-true T $value */
    #[\Override]
    public function matches(mixed $value): bool {
        if (!$this->domain->matches($value)) {
            return false;
        }

        $requiresAll = $this->keyword === 'allOf';
        if ($requiresAll) {
            return \Psl\Iter\all(
                $this->branches,
                static fn($branch) => $branch->matches($value),
            );
        }

        $matches = \Psl\Iter\reduce(
            $this->branches,
            static function ($count, $branch) use ($value) {
                $matched = $branch->matches($value);
                return $matched ? $count + 1 : $count;
            },
            0,
        );

        return $matches === 1;
    }

    /** @return T */
    #[\Override]
    public function assert(mixed $value): mixed {
        if (!$this->matches($value)) {
            throw Type\Exception\AssertException::withValue(
                $value,
                $this->keyword,
            );
        }

        return $value;
    }

    /** @return T */
    #[\Override]
    public function coerce(mixed $value): mixed {
        if ($this->matches($value)) {
            return $value;
        }

        $converted = $this->domain->coerce($value);
        if (!$this->matches($converted)) {
            throw Type\Exception\CoercionException::withValue(
                $value,
                $this->keyword,
            );
        }

        return $converted;
    }

    #[\Override]
    public function toString(): string {
        return $this->keyword;
    }
}
