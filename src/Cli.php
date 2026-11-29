<?php declare(strict_types=1);

namespace OpenApiToPsl;

use OpenApiToPsl\Generation\EndpointsGenerator;
use type OpenApiToPsl\GenerationError;
use OpenApiToPsl\Spec\SpecParser;
use Psl\Iter;
use Psl\Str\Byte;
use Psl\Type;
use Psl\Vec;

final class Cli
{
    private const int EXIT_OK = 0;
    private const int EXIT_ERROR = 1;
    private const int EXIT_USAGE = 2;
    private const string USAGE = <<<'TEXT'
        usage: openapi-to-psl <spec-path> <namespace> <output-file>

        Reads OpenAPI 3.0 or 3.1 (.json, .yaml or .yml) and writes a PHP
        `Endpoints` class with PSL validators for endpoint inputs and outputs.
        Exits with 1 when the document cannot be generated, and with 2 on wrong usage.

        TEXT;

    public static function run(List<string> $arguments): int {
        $argumentType = Type\string();
        $commandType = Type\shape([
            $argumentType,
            $argumentType,
            $argumentType,
            $argumentType,
        ]);

        if (!$commandType->matches($arguments)) {
            fwrite(STDERR, self::USAGE);
            return self::EXIT_USAGE;
        }

        $specPath = $arguments[1];
        $namespace = $arguments[2];
        $outputPath = $arguments[3];
        $extension = pathinfo($specPath, PATHINFO_EXTENSION);
        $normalizedExtension = Byte\lowercase($extension);
        $format = match ($normalizedExtension) {
            'json' => 'json',
            'yaml', 'yml' => 'yaml',
            default => null,
        };

        if ($format === null) {
            fwrite(
                STDERR,
                "openapi-to-psl: {$specPath} must end in .json, .yaml or .yml\n",
            );

            return self::EXIT_USAGE;
        }

        $isReadable = is_file($specPath) && is_readable($specPath);
        if (!$isReadable) {
            fwrite(STDERR, "openapi-to-psl: cannot read {$specPath}\n");
            return self::EXIT_ERROR;
        }

        $contents = file_get_contents($specPath);
        if ($contents === false) {
            fwrite(STDERR, "openapi-to-psl: cannot read {$specPath}\n");
            return self::EXIT_ERROR;
        }

        $spec = SpecParser::parse($contents, $format);
        if (!$spec->ok) {
            self::printErrors($spec->error);
            return self::EXIT_ERROR;
        }

        $generated = EndpointsGenerator::generate($spec->data, $namespace);
        if (!$generated->ok) {
            self::printErrors($generated->error);
            return self::EXIT_ERROR;
        }

        $output = $generated->data;
        $outputDirectory = dirname($outputPath);
        $isWritable = is_dir($outputDirectory) && is_writable($outputDirectory);
        if (!$isWritable) {
            fwrite(
                STDERR,
                "openapi-to-psl: cannot write to {$outputDirectory}\n",
            );

            return self::EXIT_ERROR;
        }

        $written = file_put_contents($outputPath, $output['source']);
        if ($written === false) {
            fwrite(STDERR, "openapi-to-psl: cannot write {$outputPath}\n");
            return self::EXIT_ERROR;
        }

        $warningLines = Vec\map(
            $output['warnings'],
            Diagnostics::warningLine(...),
        );

        Iter\apply($warningLines, static fn($it) => fwrite(STDERR, "{$it}\n"));
        return self::EXIT_OK;
    }

    private static function printErrors(List<GenerationError> $errors): void {
        $errorLines = Vec\map($errors, Diagnostics::errorLine(...));
        Iter\apply($errorLines, static fn($it) => fwrite(STDERR, "{$it}\n"));
    }
}
