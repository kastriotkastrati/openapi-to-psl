<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Diagnostics;
use type OpenApiToPsl\GenerationError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GenerationErrorsTest extends TestCase
{
    #[DataProvider('documentErrors')]
    #[DataProvider('schemaErrors')]
    #[DataProvider('valueAndNameErrors')]
    #[DataProvider('endpointErrors')]
    public function test_reports_every_error_of_a_spec_it_cannot_generate(
        string $fixture,
        List<GenerationError> $expected,
    ): void {
        $generated = Fixture::generate("errors/{$fixture}", 'App');
        self::assertSame($expected, Diagnostics::errorsOf([$generated]));
    }

    public static function endpointErrors(): iterable<string, array{string, List<GenerationError>}> {
        yield 'invalid or unsupported endpoint input' => [
            'endpoints.yaml',
            [
                [
                    'code' => 'UNSUPPORTED_ENDPOINT',
                    'pointer' => '/paths/~1proxy/$ref',
                    'reason' => 'path item references are not supported',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1pets~1{id}/get/parameters',
                    'reason' => 'path parameters must match the path template (expected [id], declared [])',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1broken~1{id',
                    'reason' => 'use balanced braces and non-empty path parameters',
                ],
                [
                    'code' => 'UNSUPPORTED_ENDPOINT',
                    'pointer' => '/paths/~1cookies/get/parameters/0/in',
                    'reason' => 'parameter location `cookie` is not supported',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1pets/post/requestBody/$ref',
                    'reason' => 'reference target `/components/requestBodies/CreatePet` does not exist',
                ],
            ],
        ];

        yield 'validator method names collide without regard to case' => [
            'endpoint-collision.yaml',
            [[
                'code' => 'INVALID_ENDPOINT',
                'pointer' => '/paths/~1second/get/responses/200/content/application~1json/schema',
                'reason' => 'duplicate validator method `validateGetpetResponse200Body()`',
            ]],
        ];

        yield 'json media keys collide after case or punctuation normalization' =>
            [
                'media-collisions.yaml',
                [
                    [
                        'code' => 'INVALID_ENDPOINT',
                        'pointer' => '/paths/~1widgets/post/requestBody/content/APPLICATION~1JSON/schema',
                        'reason' => 'duplicate validator method `validateWriteWidgetRequestBody()`',
                    ],
                    [
                        'code' => 'INVALID_ENDPOINT',
                        'pointer' => '/paths/~1widgets/post/responses/200/content/application~1vnd-widget+json/schema',
                        'reason' => 'duplicate validator method `validateWriteWidgetResponse200ApplicationVndWidgetJsonBody()`',
                    ],
                ],
            ];

        yield 'malformed json representations are not replaced by valid siblings' =>
            [
                'media-malformed.yaml',
                [
                    [
                        'code' => 'INVALID_ENDPOINT',
                        'pointer' => '/paths/~1widgets/post/requestBody/content/Application~1Vnd.Widget+JSON/schema',
                        'reason' => 'a JSON body needs `schema`',
                    ],
                    [
                        'code' => 'INVALID_ENDPOINT',
                        'pointer' => '/paths/~1widgets/post/responses/200/content/application~1problem+json',
                        'reason' => 'expected object, got null',
                    ],
                ],
            ];
    }

    public static function documentErrors(): iterable<string, array{string, List<GenerationError>}> {
        $schemas = '/components/schemas';
        yield 'undecodable JSON' => [
            'invalid.json',
            [[
                'code' => 'INVALID_DOCUMENT',
                'pointer' => '',
                'reason' => 'Syntax error',
            ]],
        ];

        yield 'a document that is not an object' => [
            'not-an-object.yaml',
            [[
                'code' => 'INVALID_DOCUMENT',
                'pointer' => '',
                'reason' => 'expected object, got array',
            ]],
        ];

        yield 'a Swagger 2.0 document' => [
            'swagger.yaml',
            [['code' => 'SWAGGER_DOCUMENT', 'pointer' => '/swagger']],
        ];

        yield 'a document without a version' => [
            'missing-version.yaml',
            [['code' => 'MISSING_VERSION', 'pointer' => '']],
        ];

        yield 'an OpenAPI version other than 3.0 and 3.1' => [
            'unsupported-version.yaml',
            [[
                'code' => 'UNSUPPORTED_VERSION',
                'pointer' => '/openapi',
                'version' => '3.2.0',
            ]],
        ];

        yield 'a schema that is neither an object nor a boolean' => [
            'schema-not-object.yaml',
            [[
                'code' => 'INVALID_SCHEMA',
                'pointer' => "{$schemas}/Pet",
                'reason' => 'expected object|bool, got int',
            ]],
        ];

        yield 'keywords with the wrong JSON type' => [
            'malformed.yaml',
            [
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/NegativeLength/minLength",
                    'reason' => 'expected uint, got int',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/NullLength/maxLength",
                    'reason' => 'expected uint, got null',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/FractionalItemCount/minItems",
                    'reason' => 'expected uint, got float',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/BooleanExclusiveBound/exclusiveMinimum",
                    'reason' => 'expected a finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InfiniteBound/maximum",
                    'reason' => 'expected a finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/ZeroDivisor/multipleOf",
                    'reason' => 'expected a positive finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/NegativeDivisor/multipleOf",
                    'reason' => 'expected a positive finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InfiniteDivisor/multipleOf",
                    'reason' => 'expected a positive finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/StringDivisor/multipleOf",
                    'reason' => 'expected a positive finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/NumericType/type",
                    'reason' => 'expected string|vec<string>, got int',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/ObjectInEnum/enum/1",
                    'reason' => 'expected scalar, got object',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/PropertiesList/properties",
                    'reason' => 'expected object, got array',
                ],
            ],
        ];

        yield 'OpenAPI 3.0 exclusive bounds require boolean flags and companion bounds' =>
            [
                'numeric-3.0.yaml',
                [
                    [
                        'code' => 'INVALID_SCHEMA',
                        'pointer' => "{$schemas}/NumericFlag/exclusiveMaximum",
                        'reason' => 'expected a boolean in OpenAPI 3.0',
                    ],
                    [
                        'code' => 'INVALID_SCHEMA',
                        'pointer' => "{$schemas}/MissingMinimum/exclusiveMinimum",
                        'reason' => '`exclusiveMinimum` requires `minimum` in OpenAPI 3.0',
                    ],
                ],
            ];
    }

    public static function schemaErrors(): iterable<string, array{string, List<GenerationError>}> {
        $schemas = '/components/schemas';
        yield 'not and discriminators' => [
            'unsupported-keywords.yaml',
            [
                [
                    'code' => 'UNSUPPORTED_KEYWORD',
                    'pointer' => "{$schemas}/Not/not",
                    'keyword' => 'not',
                ],
                [
                    'code' => 'UNSUPPORTED_KEYWORD',
                    'pointer' => "{$schemas}/Discriminated/discriminator",
                    'keyword' => 'discriminator',
                ],
            ],
        ];

        yield 'prefixItems is unavailable in OpenAPI 3.0' => [
            'tuples-3.0.yaml',
            [[
                'code' => 'UNSUPPORTED_KEYWORD',
                'pointer' => "{$schemas}/Tuple/prefixItems",
                'keyword' => 'prefixItems',
            ]],
        ];

        yield 'malformed tuple keywords and child schemas' => [
            'tuples.yaml',
            [
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/EmptyPrefix/prefixItems",
                    'reason' => 'expected non-empty-vec<object|bool>, got array',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InvalidPosition/prefixItems/1",
                    'reason' => 'expected object|bool, got int',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InvalidChild/prefixItems/1/minimum",
                    'reason' => 'expected a finite number',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InvalidTail/items",
                    'reason' => 'expected object|bool, got null',
                ],
            ],
        ];

        yield 'compositions must contain at least one valid schema' => [
            'composition.yaml',
            [
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/EmptyAlternatives/oneOf",
                    'reason' => 'expected non-empty-vec<object|bool>, got array',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/WrongContainer/anyOf",
                    'reason' => 'expected non-empty-vec<object|bool>, got object',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InvalidBranch/allOf/1",
                    'reason' => 'expected object|bool, got int',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/NullAlternatives/anyOf",
                    'reason' => 'expected non-empty-vec<object|bool>, got null',
                ],
            ],
        ];

        yield 'references that are not local schemas' => [
            'refs.yaml',
            [
                [
                    'code' => 'UNSUPPORTED_REF',
                    'pointer' => "{$schemas}/EmptyRef/\$ref",
                    'ref' => '',
                ],
                [
                    'code' => 'UNSUPPORTED_REF',
                    'pointer' => "{$schemas}/EmptySegment/\$ref",
                    'ref' => '#/components/schemas/',
                ],
                [
                    'code' => 'UNSUPPORTED_REF',
                    'pointer' => "{$schemas}/External/\$ref",
                    'ref' => 'other.yaml#/components/schemas/Pet',
                ],
                [
                    'code' => 'UNSUPPORTED_REF',
                    'pointer' => "{$schemas}/OtherComponent/\$ref",
                    'ref' => '#/components/responses/Pet',
                ],
                [
                    'code' => 'UNSUPPORTED_REF',
                    'pointer' => "{$schemas}/Deep/\$ref",
                    'ref' => '#/components/schemas/Pet/properties/id',
                ],
                [
                    'code' => 'UNKNOWN_REF',
                    'pointer' => "{$schemas}/Missing/\$ref",
                    'ref' => '#/components/schemas/a~1b~0c',
                    'name' => 'a/b~c',
                ],
                [
                    'code' => 'UNKNOWN_REF',
                    'pointer' => "{$schemas}/EscapedTilde/\$ref",
                    'ref' => '#/components/schemas/~01',
                    'name' => '~1',
                ],
                [
                    'code' => 'REF_WITH_SIBLING',
                    'pointer' => "{$schemas}/Sibling/nullable",
                    'keyword' => 'nullable',
                ],
            ],
        ];

        yield 'same-instance schema cycles' => [
            'recursive.yaml',
            [
                [
                    'code' => 'RECURSIVE_SCHEMA',
                    'pointer' => "{$schemas}/Node",
                    'cycle' => ['Node'],
                ],
                [
                    'code' => 'RECURSIVE_SCHEMA',
                    'pointer' => "{$schemas}/A",
                    'cycle' => ['A', 'B'],
                ],
                [
                    'code' => 'RECURSIVE_SCHEMA',
                    'pointer' => "{$schemas}/B",
                    'cycle' => ['B', 'A'],
                ],
            ],
        ];

        yield 'OpenAPI 3.0 rejects 3.1 boolean schemas and const' => [
            'basic-schemas-3.0.yaml',
            [
                [
                    'code' => 'BOOLEAN_SCHEMA',
                    'pointer' => "{$schemas}/TrueSchema",
                ],
                [
                    'code' => 'BOOLEAN_SCHEMA',
                    'pointer' => "{$schemas}/BooleanItems/items",
                ],
                [
                    'code' => 'BOOLEAN_SCHEMA',
                    'pointer' => "{$schemas}/BooleanProperty/properties/key",
                ],
                [
                    'code' => 'BOOLEAN_SCHEMA',
                    'pointer' => "{$schemas}/BooleanBranch/allOf/1",
                ],
                [
                    'code' => 'UNSUPPORTED_KEYWORD',
                    'pointer' => "{$schemas}/ConstNumber/const",
                    'keyword' => 'const',
                ],
                [
                    'code' => 'UNSUPPORTED_KEYWORD',
                    'pointer' => "{$schemas}/ConstNull/const",
                    'keyword' => 'const',
                ],
            ],
        ];

        yield 'const requires a scalar value or null' => [
            'const.yaml',
            [
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/ObjectConst/const",
                    'reason' => 'expected scalar, got object',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/ListConst/const",
                    'reason' => 'expected scalar, got array',
                ],
                [
                    'code' => 'INVALID_SCHEMA',
                    'pointer' => "{$schemas}/InfiniteConst/const",
                    'reason' => 'expected a finite number',
                ],
            ],
        ];

        yield 'types and object shapes v1 cannot build' => [
            'types.yaml',
            [
                ['code' => 'MISSING_TYPE', 'pointer' => "{$schemas}/NoType"],
                [
                    'code' => 'MISSING_TYPE',
                    'pointer' => "{$schemas}/UnknownKeyword",
                ],
                [
                    'code' => 'UNSUPPORTED_TYPE',
                    'pointer' => "{$schemas}/TwoTypes/type",
                    'type' => 'string, integer',
                ],
                [
                    'code' => 'UNSUPPORTED_TYPE',
                    'pointer' => "{$schemas}/File/type",
                    'type' => 'file',
                ],
                ['code' => 'MISSING_ITEMS', 'pointer' => "{$schemas}/NoItems"],
                [
                    'code' => 'PROPERTIES_WITH_ADDITIONAL_SCHEMA',
                    'pointer' => "{$schemas}/PropertiesAndMap/additionalProperties",
                ],
                [
                    'code' => 'UNDEFINED_REQUIRED_PROPERTY',
                    'pointer' => "{$schemas}/UndefinedRequired/required/1",
                    'property' => 'b',
                ],
            ],
        ];
    }

    public static function valueAndNameErrors(): iterable<string, array{string, List<GenerationError>}> {
        $schemas = '/components/schemas';
        yield 'enum values v1 cannot write' => [
            'enums.yaml',
            [
                [
                    'code' => 'NON_FINITE_ENUM_VALUE',
                    'pointer' => "{$schemas}/NotFinite/enum/1",
                ],
                [
                    'code' => 'UNSAFE_ENUM_VALUE',
                    'pointer' => "{$schemas}/Unsafe/enum/1",
                ],
                [
                    'code' => 'UNSAFE_ENUM_VALUE',
                    'pointer' => "{$schemas}/Unsafe/enum/2",
                ],
                [
                    'code' => 'UNSAFE_ENUM_VALUE',
                    'pointer' => "{$schemas}/Unsafe/enum/3",
                ],
                [
                    'code' => 'UNSAFE_ENUM_VALUE',
                    'pointer' => "{$schemas}/Unsafe/enum/4",
                ],
                [
                    'code' => 'ENUM_TYPE_MISMATCH',
                    'pointer' => "{$schemas}/Mismatch/enum/1",
                ],
                [
                    'code' => 'ENUM_TYPE_MISMATCH',
                    'pointer' => "{$schemas}/Mismatch/enum/2",
                ],
            ],
        ];

        yield 'schema names that cannot become identifiers' => [
            'names.yaml',
            [
                [
                    'code' => 'INVALID_SCHEMA_NAME',
                    'pointer' => "{$schemas}/1Pet",
                    'name' => '1Pet',
                ],
                [
                    'code' => 'INVALID_SCHEMA_NAME',
                    'pointer' => "{$schemas}/bad name",
                    'name' => 'bad name',
                ],
                [
                    'code' => 'INVALID_SCHEMA_NAME',
                    'pointer' => "{$schemas}/evil*~1\nname",
                    'name' => "evil*/\nname",
                ],
                [
                    'code' => 'RESERVED_SCHEMA_NAME',
                    'pointer' => "{$schemas}/String",
                    'name' => 'String',
                ],
                [
                    'code' => 'RESERVED_SCHEMA_NAME',
                    'pointer' => "{$schemas}/object",
                    'name' => 'object',
                ],
            ],
        ];

        yield 'schema names that become the same method' => [
            'collisions.yaml',
            [
                [
                    'code' => 'SCHEMA_NAME_COLLISION',
                    'pointer' => "{$schemas}/PetOwner",
                    'name' => 'PetOwner',
                    'collidesWith' => 'pet_owner',
                    'method' => 'componentPetOwnerSchema',
                ],
                [
                    'code' => 'SCHEMA_NAME_COLLISION',
                    'pointer' => "{$schemas}/PETOWNER",
                    'name' => 'PETOWNER',
                    'collidesWith' => 'pet_owner',
                    'method' => 'componentPETOWNERSchema',
                ],
                [
                    'code' => 'SCHEMA_NAME_COLLISION',
                    'pointer' => "{$schemas}/Pet-v2",
                    'name' => 'Pet-v2',
                    'collidesWith' => 'Pet.v2',
                    'method' => 'componentPetV2Schema',
                ],
            ],
        ];

        yield 'property names that cannot be written in a docblock' => [
            'unsafe-properties.yaml',
            [
                [
                    'code' => 'UNSAFE_PROPERTY_NAME',
                    'pointer' => "{$schemas}/Pet/properties/it's",
                    'property' => "it's",
                ],
                [
                    'code' => 'UNSAFE_PROPERTY_NAME',
                    'pointer' => "{$schemas}/Pet/properties/a*~1b",
                    'property' => 'a*/b',
                ],
                [
                    'code' => 'UNSAFE_PROPERTY_NAME',
                    'pointer' => "{$schemas}/Pet/properties/new\nline",
                    'property' => "new\nline",
                ],
                [
                    'code' => 'UNSAFE_PROPERTY_NAME',
                    'pointer' => "{$schemas}/Pet/properties/back\\slash",
                    'property' => 'back\slash',
                ],
                [
                    'code' => 'UNSAFE_PROPERTY_NAME',
                    'pointer' => "{$schemas}/Pet/properties/tab\there",
                    'property' => "tab\there",
                ],
            ],
        ];
    }
}
