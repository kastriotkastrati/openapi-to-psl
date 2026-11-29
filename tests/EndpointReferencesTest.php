<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Diagnostics;
use PHPUnit\Framework\TestCase;

final class EndpointReferencesTest extends TestCase
{
    public function test_direct_and_chained_references_generate_the_inline_validators(): void {
        $namespace = 'Fixture\Refs';
        $inline = Fixture::generate('endpoint-refs-inline.yaml', $namespace);
        $direct = Fixture::generate('endpoint-refs-direct.yaml', $namespace);
        $chained = Fixture::generate('endpoint-refs-chained.yaml', $namespace);
        self::assertSame(
            [],
            Diagnostics::errorsOf([$inline, $direct, $chained]),
        );

        self::assertTrue($inline->ok);
        self::assertTrue($direct->ok);
        self::assertTrue($chained->ok);
        self::assertSame($inline->data, $direct->data);
        self::assertSame($inline->data, $chained->data);
        $source = $chained->data['source'];
        self::assertStringContainsString(<<<'PHP'
                /** @return array{'id': string, ...}|null */
                public static function validateUpdateWidgetPathParameters(mixed $value): array|bool|float|int|string|null
                {
                    $validator = Type\shape(['id' => Type\string()], true);
                    return self::coerceOrNull($validator, $value);
                }
                /** @return array{'id'?: bool, ...}|null */
                public static function validateUpdateWidgetQueryParameters(mixed $value): array|bool|float|int|string|null
                {
                    $validator = Type\shape(['id' => Type\optional(Type\bool())], true);
                    return self::coerceOrNull($validator, $value);
                }
                /** @return string|null */
                public static function validateUpdateWidgetRequestBody(mixed $value): array|bool|float|int|string|null
                {
                    $validator = Type\string();
                    return self::matchOrNull($validator, $value);
                }
                /** @return int|null */
                public static function validateUpdateWidgetResponse201Body(mixed $value): array|bool|float|int|string|null
                {
                    $validator = Type\int();
                    return self::matchOrNull($validator, $value);
                }
                /** @return bool|null */
                public static function validateUpdateWidgetResponse2XXBody(mixed $value): array|bool|float|int|string|null
                {
                    $validator = Type\bool();
                    return self::matchOrNull($validator, $value);
                }
                /** @return int|float|null */
                public static function validateUpdateWidgetResponseDefaultBody(mixed $value): array|bool|float|int|string|null
                {
                    $validator = Type\num();
                    return self::matchOrNull($validator, $value);
                }
            PHP, $source);

        self::assertStringNotContainsString(
            'validateUpdateWidgetResponse204Body',
            $source,
        );
    }

    public function test_reports_the_offending_reference_or_component_pointer(): void {
        $generated = Fixture::generate(
            'errors/endpoint-refs.yaml',
            'Fixture\Refs',
        );

        self::assertSame(
            [
                [
                    'code' => 'UNSUPPORTED_ENDPOINT',
                    'pointer' => '/paths/~1invalid-references/parameters/0/$ref',
                    'reason' => 'expected a `parameters` component reference, got `responses`',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1invalid-references/parameters/1/$ref',
                    'reason' => 'a reference must be a non-empty string',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1invalid-references/parameters/2/$ref',
                    'reason' => 'malformed URI fragment in endpoint reference',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1invalid-references/parameters/3/$ref',
                    'reason' => 'malformed JSON Pointer escape in endpoint reference',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/paths/~1invalid-references/parameters/4/$ref',
                    'reason' => 'expected an endpoint reference of the form `#/components/parameters/<name>`',
                ],
                [
                    'code' => 'UNSUPPORTED_ENDPOINT',
                    'pointer' => '/paths/~1invalid-references/post/requestBody/$ref',
                    'reason' => 'external endpoint references are not supported',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/components/responses/B/$ref',
                    'reason' => 'cyclic reference to `/components/responses/A`',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/components/responses/NotAnObject',
                    'reason' => 'expected object, got int',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/components/responses/MissingAlias/$ref',
                    'reason' => 'reference target `/components/responses/Absent~1Response` does not exist',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/components/responses/Self/$ref',
                    'reason' => 'cyclic reference to `/components/responses/Self`',
                ],
                [
                    'code' => 'INVALID_ENDPOINT',
                    'pointer' => '/components/requestBodies',
                    'reason' => 'expected object, got array',
                ],
            ],
            Diagnostics::errorsOf([$generated]),
        );
    }
}
