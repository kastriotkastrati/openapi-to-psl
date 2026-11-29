<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use type OpenApiToPsl\Spec\NumericLimits;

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
    const?: EnumValue,
    enum: ?NonEmptyList<EnumValue>,
    properties: List<NamedSchema>,
    required: List<string>,
    prefixItems: List<SchemaNode|BooleanSchema>,
    items: SchemaNode|BooleanSchema|null,
    additionalProperties: SchemaNode|BooleanSchema|null,
    minLength: ?NonNegativeInt,
    maxLength: ?NonNegativeInt,
    minItems: ?NonNegativeInt,
    maxItems: ?NonNegativeInt,
    numericConstraints: NumericLimits,
    compositions: List<SchemaComposition>,
    not: SchemaNode|BooleanSchema|null,
    pattern: ?string,
};

final readonly class SchemaNode
{
    public function __construct(
        public string $pointer,
        public List<string> $keywords,
        public SchemaValues $values,
    ) {}
}
