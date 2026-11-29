<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Diagnostics;
use PHPUnit\Framework\TestCase;

final class EndpointsGeneratorTest extends TestCase
{
    public function test_generates_the_golden_endpoints_and_warnings(): void {
        $directory = __DIR__;
        $golden = file_get_contents("{$directory}/Fixtures/Endpoints.php");
        $generated = Fixture::generate(
            'features.yaml',
            'OpenApiToPsl\Tests\Fixtures',
        );

        $errors = Diagnostics::errorsOf([$generated]);
        self::assertSame([], $errors);
        self::assertTrue($generated->ok);
        $output = $generated->data;
        self::assertSame($golden, $output['source']);
        self::assertStringNotContainsString(
            'function componentUnusedSchema',
            $output['source'],
        );

        self::assertSame(
            [
                self::unchecked(
                    '/components/schemas/Constrained/properties/code',
                    'pattern',
                ),
                self::unchecked(
                    '/components/schemas/Constrained/properties/code',
                    'format',
                ),
                self::unchecked(
                    '/components/schemas/Constrained/properties/maybe',
                    'readOnly',
                ),
                self::unchecked(
                    '/components/schemas/v1.Odd_name-here/properties/a~1b~0c',
                    'format',
                ),
            ],
            $output['warnings'],
        );
    }

    public function test_names_real_world_operations_and_validates_decoded_parameters(): void {
        $generated = Fixture::generate('endpoint-metadata.yaml', 'App');
        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        $source = $generated->data['source'];
        self::assertStringContainsString(
            'function validateMetaRootResponse200Body(',
            $source,
        );

        self::assertStringContainsString(
            'function validateGetAccountQueryParameters(',
            $source,
        );

        self::assertStringNotContainsString(
            'function validateMetaRootRequestBody(',
            $source,
        );
    }

    public function test_emits_only_reachable_components_and_runtime_helpers(): void {
        $generated = Fixture::generate('dependencies.yaml', 'App\Api');
        $errors = Diagnostics::errorsOf([$generated]);
        self::assertSame([], $errors);
        self::assertTrue($generated->ok);
        $source = $generated->data['source'];
        $required = [
            'componentEnvelopeSchema',
            'componentV1TokenSchema',
            'matchOrNull',
            'oneOf',
        ];

        $unused = [
            'componentUnusedSchema',
            'componentUnusedCycleSchema',
            'coerceOrNull',
            'allOf',
        ];

        foreach ($required as $method) {
            self::assertStringContainsString(
                "private static function {$method}(",
                $source,
            );
        }

        foreach ($unused as $method) {
            self::assertStringNotContainsString("function {$method}(", $source);
        }

        self::assertStringContainsString(
            'class OpenApiCompositionType',
            $source,
        );

        self::assertStringNotContainsString(
            'class OpenApiDeferredType',
            $source,
        );

        self::assertStringNotContainsString('class OpenApiLengthType', $source);
        self::assertStringNotContainsString(
            'class OpenApiNumericConstraintsType',
            $source,
        );
    }

    public function test_openapi_3_0_exclusive_flags_use_the_companion_bounds(): void {
        $generated = Fixture::generate('numeric-3.0.yaml', 'App\Api');
        $errors = Diagnostics::errorsOf([$generated]);
        self::assertSame([], $errors);
        self::assertTrue($generated->ok);
        $output = $generated->data;
        self::assertSame([], $output['warnings']);
        self::assertStringContainsString(
            "['maximum' => 5, 'exclusiveMinimum' => 1]",
            $output['source'],
        );

        self::assertStringContainsString(
            "['minimum' => 0.5, 'maximum' => 2.5, 'exclusiveMaximum' => 2.5, 'multipleOf' => 0.5]",
            $output['source'],
        );
    }

    public function test_generates_from_an_openapi_3_0_json_document(): void {
        $generated = Fixture::generate('minimal.json', 'App\Api');
        $errors = Diagnostics::errorsOf([$generated]);
        self::assertSame([], $errors);
        self::assertTrue($generated->ok);
        $output = $generated->data;
        self::assertSame(<<<'PHP'
            <?php

            declare (strict_types=1);
            namespace App\Api;

            use Psl\Type;
            /**
             * @psalm-type Tag = array{'name': string|null, 'counts'?: array<array-key, int>, ...}
             */
            final class Endpoints
            {
                /** @return Tag|null */
                public static function validateGetTagResponse200Body(mixed $value): array|bool|float|int|string|null
                {
                    $validator = self::componentTagSchema();
                    return self::matchOrNull($validator, $value);
                }
                /** @return Type\TypeInterface<Tag> */
                private static function componentTagSchema(): Type\TypeInterface
                {
                    return Type\shape(['name' => Type\nullable(Type\string()), 'counts' => Type\optional(Type\dict(Type\array_key(), Type\int()))], true);
                }
                /**
                 * @template T
                 * @param Type\TypeInterface<T> $validator
                 * @return T|null
                 */
                private static function matchOrNull(Type\TypeInterface $validator, mixed $value): mixed
                {
                    if (!$validator->matches($value)) {
                        return null;
                    }
                    return $value;
                }
            }

            PHP, $output['source']);

        self::assertSame([], $output['warnings']);
    }

    public function test_generates_an_empty_class_without_operations(): void {
        $generated = Fixture::generate('no-schemas.yaml', 'App');
        $errors = Diagnostics::errorsOf([$generated]);
        self::assertSame([], $errors);
        self::assertTrue($generated->ok);
        $output = $generated->data;
        self::assertSame(<<<'PHP'
            <?php

            declare (strict_types=1);
            namespace App;

            final class Endpoints
            {
            }

            PHP, $output['source']);
    }

    public function test_rejects_a_namespace_that_php_cannot_declare(): void {
        $generated = Fixture::generate('minimal.json', "App\\1Api;\n");
        self::assertSame(
            [[
                'code' => 'INVALID_NAMESPACE',
                'pointer' => '',
                'name' => "App\\1Api;\n",
            ]],
            Diagnostics::errorsOf([$generated]),
        );
    }

    public function test_renders_error_lines_with_control_characters_escaped(): void {
        $line = Diagnostics::errorLine([
            'code' => 'INVALID_SCHEMA_NAME',
            'pointer' => "/components/schemas/a\e[31m",
            'name' => "a\e[31m",
        ]);

        self::assertSame(
            'error[INVALID_SCHEMA_NAME] /components/schemas/a\033[31m: the schema name `a\033[31m` cannot become a method name; it must start with a letter and contain only letters, digits, `.`, `-` and `_`',
            $line,
        );
    }

    private static function unchecked(
        string $pointer,
        string $keyword,
    ): array{
        code: 'UNCHECKED_KEYWORD',
        pointer: string,
        keyword: string,
    } {
        return [
            'code' => 'UNCHECKED_KEYWORD',
            'pointer' => "{$pointer}/{$keyword}",
            'keyword' => $keyword,
        ];
    }
}
