<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Diagnostics;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class ComposedConstraintsTest extends TestCase
{
    public function test_enforces_composed_constraints_on_decoded_bodies(): void {
        $generated = Fixture::generate(
            'composed-constraints.yaml',
            'ComposedConstraintsRuntime',
        );

        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        self::assertSame([], $generated->data['warnings']);
        $source = $generated->data['source'];
        $file = tmpfile();
        self::assertIsResource($file);
        self::assertSame(strlen($source), fwrite($file, $source));
        $path = stream_get_meta_data($file)['uri'];
        require $path;
        fclose($file);
        $validator = new ReflectionMethod(
            'ComposedConstraintsRuntime\Endpoints',
            'validateSetConfigRequestBody',
        );

        $valid = [
            'name' => 'settings',
            'revision' => 1,
            'limit' => PHP_INT_MAX,
            'mode' => '*/',
            'extra' => 4,
        ];

        self::assertSame($valid, $validator->invoke(null, $valid));
        self::assertNull($validator->invoke(null, ['name' => 'settings']));
        $invalidFields = [
            ['revision' => '1'],
            ['extra' => '4'],
            ['limit' => 4.5],
            ['impossible' => PHP_INT_MIN],
            ['name' => 'bad name'],
            ['name' => 'toolongxx'],
            ['mode' => 'unknown'],
            ['forbidden' => 1],
        ];

        foreach ($invalidFields as $fields) {
            $payload = array_replace($valid, $fields);
            self::assertNull($validator->invoke(null, $payload));
        }
    }
}
