<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

final readonly class BooleanSchema
{
    public function __construct(public string $pointer, public bool $value) {}
}
