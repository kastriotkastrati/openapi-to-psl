<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Diagnostics;
use type OpenApiToPsl\GenerationWarning;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\Iter;
use ReflectionMethod;
use stdClass;

final class BasicSchemasTest extends TestCase
{
    private const string OPENAPI_31 = 'OpenApiToPsl\Tests\Basics31';
    private const string OPENAPI_30 = 'OpenApiToPsl\Tests\Basics30';

    #[\Override]
    public static function setUpBeforeClass(): void {
        self::loadEndpoints('basic-schemas.yaml', self::OPENAPI_31, [[
            'code' => 'UNCHECKED_KEYWORD',
            'pointer' => '/paths/~1basics/post/responses/203/content/application~1json/schema/readOnly',
            'keyword' => 'readOnly',
        ]]);

        self::loadEndpoints('basic-schemas-3.0.yaml', self::OPENAPI_30, []);
    }

    public function test_unconstrained_bodies_accept_decoded_values_but_not_objects_or_resources(): void {
        $resource = tmpfile();
        self::assertIsResource($resource);
        $methods = [
            'validateBasicsRequestBody',
            'validateBasicsResponse200Body',
            'validateBasicsResponse202Body',
            'validateBasicsResponse203Body',
        ];

        Iter\apply($methods, static function ($method) use ($resource) {
            $namespace = self::OPENAPI_31;
            $validator = new ReflectionMethod(
                "{$namespace}\\Endpoints",
                $method,
            );

            $values = [null, false, 0, 2.5, '', [], ['a' => ['b' => true]]];
            Iter\apply($values, static fn($value) => self::assertSame($value, $validator->invoke(
                null,
                $value,
            )));

            self::assertNull($validator->invoke(null, new stdClass()));
            self::assertNull($validator->invoke(null, $resource));
        });

        fclose($resource);
    }

    #[DataProvider('bodyExamples')]
    public function test_response_bodies_enforce_basic_schemas(
        int $status,
        mixed $input,
        mixed $expected,
    ): void {
        $namespace = self::OPENAPI_31;
        $validator = new ReflectionMethod(
            "{$namespace}\\Endpoints",
            "validateBasicsResponse{$status}Body",
        );

        self::assertSame($expected, $validator->invoke(null, $input));
    }

    public static function bodyExamples(): iterable<string, array{int, mixed, mixed}> {
        $scalars = [
            'text' => "a'*/\\\n",
            'count' => 1,
            'decimal' => 2.0,
            'enabled' => false,
            'empty' => null,
            'unconstrained' => ['a' => 1],
        ];

        yield 'false schema rejects a scalar' => [201, false, null];
        yield 'false schema rejects a dictionary' => [201, [], null];
        yield 'free-form object keeps numeric keys and arbitrary values' => [
            204,
            [1 => 'a', 'b' => [true]],
            [1 => 'a', 'b' => [true]],
        ];

        yield 'object does not coerce a scalar' => [204, 'a', null];
        yield 'closed object without properties accepts empty input' => [
            205,
            [],
            [],
        ];

        yield 'closed object without properties rejects extra keys' => [
            205,
            ['a' => false],
            null,
        ];

        yield 'false items accepts an empty list' => [206, [], []];
        yield 'false items rejects every element' => [206, [null], null];
        yield 'oneOf accepts just the true branch' => [207, 'x', 'x'];
        yield 'oneOf rejects a value matching true and the integer branch' => [
            207,
            2,
            null,
        ];

        yield 'scalar consts keep exact values' => [208, $scalars, $scalars];
        yield 'integer const does not match a numeric string' => [
            208,
            [...$scalars, 'count' => '1'],
            null,
        ];

        yield 'float const does not match a PHP integer' => [
            208,
            [...$scalars, 'decimal' => 2],
            null,
        ];

        yield 'boolean const does not match zero' => [
            208,
            [...$scalars, 'enabled' => 0],
            null,
        ];

        yield 'null const does not match false' => [
            208,
            [...$scalars, 'empty' => false],
            null,
        ];

        yield 'all siblings and const must pass' => [209, 2, 2];
        yield 'satisfying the enum and bounds is not enough' => [209, 3, null];
        yield 'const cannot override the enum' => [210, 2, null];
        yield 'const cannot override the type' => [211, 2, null];
        yield 'const without a type still checks numeric bounds' => [
            212,
            2,
            null,
        ];

        yield 'const with enum still checks length bounds' => [213, 'aa', null];
        yield 'const cannot override oneOf exclusivity' => [214, 2, null];
        yield 'explicit null has to appear in the enum too' => [
            215,
            [null],
            null,
        ];

        yield 'const narrows a reference' => [216, 'b', null];
        yield 'const can match a reference' => [216, 'a', 'a'];
        yield 'true items accepts every decoded element' => [
            217,
            [null, false, ['a' => 3]],
            [null, false, ['a' => 3]],
        ];

        yield 'const without a type still checks length bounds' => [
            218,
            'aa',
            null,
        ];

        yield 'const with a type still checks numeric bounds' => [219, 2, null];
        yield 'map value schema can require null' => [
            220,
            ['a' => null],
            ['a' => null],
        ];

        yield 'map value schema rejects non-null' => [220, ['a' => 0], null];
    }

    public function test_openapi_30_additional_properties_boolean_flags_remain_valid(): void {
        $namespace = self::OPENAPI_30;
        $open = new ReflectionMethod(
            "{$namespace}\\Endpoints",
            'validateObjectFlagsResponse200Body',
        );

        $closed = new ReflectionMethod(
            "{$namespace}\\Endpoints",
            'validateObjectFlagsResponse201Body',
        );

        $body = ['extra' => 42];
        self::assertSame($body, $open->invoke(null, $body));
        self::assertSame([], $closed->invoke(null, []));
        self::assertNull($closed->invoke(null, $body));
    }

    private static function loadEndpoints(
        string $fixture,
        string $namespace,
        List<GenerationWarning> $warnings,
    ): void {
        $generated = Fixture::generate($fixture, $namespace);
        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        self::assertSame($warnings, $generated->data['warnings']);
        $file = tmpfile();
        self::assertIsResource($file);
        $source = $generated->data['source'];
        $bytes = fwrite($file, $source);
        self::assertSame(strlen($source), $bytes);
        $metadata = stream_get_meta_data($file);
        require $metadata['uri'];
        fclose($file);
    }
}
