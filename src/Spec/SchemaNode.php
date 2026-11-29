<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

type EnumValue = string|int|float|bool|null;
type NamedSchema = array{name: string, schema: SchemaNode|BooleanSchema};
type CompositionKeyword = 'anyOf'|'oneOf'|'allOf';
type SchemaComposition = array{
    keyword: CompositionKeyword,
    schemas: NonEmptyList<SchemaNode|BooleanSchema>,
};
type SchemaValues = array{
    ref: ?string,
    types: List<string>,
    nullable: bool,
    enum: ?NonEmptyList<EnumValue>,
    properties: List<NamedSchema>,
    required: List<string>,
    items: SchemaNode|BooleanSchema|null,
    additionalProperties: SchemaNode|BooleanSchema|null,
    minLength: ?NonNegativeInt,
    maxLength: ?NonNegativeInt,
    minItems: ?NonNegativeInt,
    maxItems: ?NonNegativeInt,
    minimum: int|float|null,
    compositions: List<SchemaComposition>,
};

final readonly class SchemaNode
{
    public function __construct(
        public string $pointer,
        public List<string> $keywords,
        public SchemaValues $values,
    ) {}
}
