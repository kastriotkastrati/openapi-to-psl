<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Generation\EndpointsGenerator;
use type OpenApiToPsl\Generation\Generated;
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\SpecParser;
use PHPUnit\Framework\TestCase;
use Psl\Str\Byte;

final class Fixture
{
    public static function generate(
        string $fixture,
        string $namespace,
    ): Result<Generated, NonEmptyList<GenerationError>> {
        $directory = __DIR__;
        $path = "{$directory}/Fixtures/{$fixture}";
        $contents = file_get_contents($path);
        if ($contents === false) {
            TestCase::fail("Could not read fixture {$path}");
        }

        $format = Byte\ends_with($fixture, '.json') ? 'json' : 'yaml';
        $spec = SpecParser::parse($contents, $format);
        if (!$spec->ok) {
            return $spec;
        }

        return EndpointsGenerator::generate($spec->data, $namespace);
    }
}
