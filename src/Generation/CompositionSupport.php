<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use type OpenApiToPsl\Generation\CompositionHelper;

final class CompositionSupport
{
    public static function method(CompositionHelper $helper): string {
        return match ($helper) {
            'oneOf' => <<<'PHP'
                    /**
                     * @template T
                     * @param Type\TypeInterface<T> $first
                     * @param Type\TypeInterface<T> $second
                     * @param Type\TypeInterface<T> ...$rest
                     * @return Type\TypeInterface<T>
                     */
                    private static function oneOf(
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
                PHP,
            'allOf' => <<<'PHP'
                    /**
                     * @template T
                     * @param Type\TypeInterface<T> $first
                     * @param Type\TypeInterface<mixed> ...$rest
                     * @return Type\TypeInterface<T>
                     */
                    private static function allOf(
                        Type\TypeInterface $first,
                        Type\TypeInterface ...$rest,
                    ): Type\TypeInterface {
                        return new OpenApiCompositionType($first, $rest, 'allOf');
                    }
                PHP,
        };
    }

    public static function typeDeclaration(): string {
        return <<<'PHP'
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
            PHP;
    }
}
