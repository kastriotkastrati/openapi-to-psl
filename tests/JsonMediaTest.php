<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\{Diagnostics, Result};
use PHPUnit\Framework\TestCase;
use Psl\Str\Byte;
use Psl\Vec;
use ReflectionClass;
use ReflectionMethod;

final class JsonMediaTest extends TestCase
{
    public function test_declared_json_representations_have_independent_validators(): void {
        $namespace = 'OpenApiToPsl\Tests\Media';
        $generated = Fixture::generate('media.yaml', $namespace);
        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        $source = $generated->data['source'];
        $path = tempnam(__DIR__, 'media-');
        self::assertIsString($path);
        $written = file_put_contents($path, $source);
        $loaded = Result::from(static fn() => require $path);
        unlink($path);
        self::assertSame(Byte\length($source), $written);
        self::assertTrue($loaded->ok);
        $class = "{$namespace}\\Endpoints";
        self::assertTrue(class_exists($class, autoload: false));
        $endpoints = new ReflectionClass($class);
        $publicMethods = $endpoints->getMethods(ReflectionMethod::IS_PUBLIC);
        $methodNames = Vec\map($publicMethods, static fn($method) => $method->getName());
        self::assertSame(
            [
                'validateWriteWidgetRequestApplicationVndWidgetJsonBody',
                'validateWriteWidgetRequestBody',
                'validateWriteWidgetResponse200ApplicationProblemJsonBody',
                'validateWriteWidgetResponse200ApplicationVndWidgetJsonBody',
                'validateWriteWidgetResponse422Body',
            ],
            Vec\sort($methodNames),
        );

        $request = $endpoints->getMethod('validateWriteWidgetRequestBody');
        $vendorRequest = $endpoints->getMethod(
            'validateWriteWidgetRequestApplicationVndWidgetJsonBody',
        );

        $vendorResponse = $endpoints->getMethod(
            'validateWriteWidgetResponse200ApplicationVndWidgetJsonBody',
        );

        $problemResponse = $endpoints->getMethod(
            'validateWriteWidgetResponse200ApplicationProblemJsonBody',
        );

        $onlyProblem = $endpoints->getMethod(
            'validateWriteWidgetResponse422Body',
        );

        self::assertSame('widget', $request->invoke(null, 'widget'));
        self::assertNull($request->invoke(null, 7));
        self::assertSame(7, $vendorRequest->invoke(null, 7));
        self::assertNull($vendorRequest->invoke(null, '7'));
        self::assertSame(false, $vendorResponse->invoke(null, false));
        self::assertNull($vendorResponse->invoke(null, 7));
        self::assertSame(7, $problemResponse->invoke(null, 7));
        self::assertNull($problemResponse->invoke(null, false));
        self::assertSame('invalid widget', $onlyProblem->invoke(
            null,
            'invalid widget',
        ));

        self::assertNull($onlyProblem->invoke(null, 7));
    }

    public function test_non_json_media_and_wildcards_generate_no_body_validators(): void {
        $generated = Fixture::generate('non-json-media.yaml', 'App');
        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        self::assertSame(<<<'PHP'
            <?php

            declare (strict_types=1);
            namespace App;

            final class Endpoints
            {
            }

            PHP, $generated->data['source']);
    }
}
