<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;































final readonly class SchemaNode
{
    public function __construct(
        public string $pointer,
        public array $keywords,
        public mixed $values,
    ) {}
}
