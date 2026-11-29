<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use PHPUnit\Framework\TestCase;
use Psl\Str;

final class CliTest extends TestCase
{
    public function test_writes_endpoint_validators_and_prints_warnings(): void {
        $root = dirname(__DIR__);
        $output = self::temporaryPath();
        $run = self::runCli([
            "{$root}/tests/Fixtures/features.yaml",
            'OpenApiToPsl\Tests\Fixtures',
            $output,
        ]);

        $written = file_get_contents($output);
        unlink($output);
        $schemas = '/components/schemas';
        self::assertSame(0, $run['exit']);
        self::assertSame('', $run['stdout']);
        self::assertSame(
            Str\join([
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/code/minLength: `minLength` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/code/maxLength: `maxLength` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/code/pattern: `pattern` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/code/format: `format` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/count/minimum: `minimum` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/count/maximum: `maximum` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/count/multipleOf: `multipleOf` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/ratio/minimum: `minimum` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/Constrained/properties/maybe/readOnly: `readOnly` is not checked by the generated type\n",
                "warning[UNCHECKED_KEYWORD] {$schemas}/v1.Odd_name-here/properties/a~1b~0c/format: `format` is not checked by the generated type\n",
            ], ''),
            $run['stderr'],
        );

        self::assertSame(
            file_get_contents("{$root}/tests/Fixtures/Endpoints.php"),
            $written,
        );
    }

    public function test_prints_every_error_and_writes_nothing_when_the_spec_cannot_be_generated(): void {
        $root = dirname(__DIR__);
        $output = self::temporaryPath();
        $run = self::runCli([
            "{$root}/tests/Fixtures/errors/recursive.yaml",
            'App',
            $output,
        ]);

        $isWritten = file_exists($output);
        $suffix = 'and PSL has no lazy type to build it with';
        self::assertSame(1, $run['exit']);
        self::assertSame('', $run['stdout']);
        self::assertSame(
            Str\join([
                "error[RECURSIVE_SCHEMA] /components/schemas/Node: the schema is recursive through `Node`, {$suffix}\n",
                "error[RECURSIVE_SCHEMA] /components/schemas/A: the schema is recursive through `A`, `B`, {$suffix}\n",
                "error[RECURSIVE_SCHEMA] /components/schemas/B: the schema is recursive through `B`, `A`, {$suffix}\n",
            ], ''),
            $run['stderr'],
        );

        self::assertFalse($isWritten);
    }

    public function test_prints_the_usage_and_exits_with_2_without_three_arguments(): void {
        $run = self::runCli([]);
        self::assertSame(2, $run['exit']);
        self::assertSame('', $run['stdout']);
        self::assertSame(
            Str\join([
                'usage: openapi-to-psl <spec-path> <namespace> <output-file>',
                '',
                'Reads OpenAPI 3.0 or 3.1 (.json, .yaml or .yml) and writes a PHP',
                '`Endpoints` class with PSL validators for endpoint inputs and outputs.',
                'Exits with 1 when the document cannot be generated, and with 2 on wrong usage.',
                '',
            ], "\n"),
            $run['stderr'],
        );
    }

    public function test_rejects_a_spec_path_without_a_json_or_yaml_extension(): void {
        $run = self::runCli(['spec.txt', 'App', 'Endpoints.php']);
        self::assertSame(2, $run['exit']);
        self::assertSame(
            "openapi-to-psl: spec.txt must end in .json, .yaml or .yml\n",
            $run['stderr'],
        );
    }

    private static function runCli(List<string> $arguments): array{exit: int, stdout: string, stderr: string} {
        $root = dirname(__DIR__);
        $stdoutFile = tmpfile();
        $stderrFile = tmpfile();
        self::assertIsResource($stdoutFile);
        self::assertIsResource($stderrFile);
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, "{$root}/bin/openapi-to-psl", ...$arguments],
            [1 => $stdoutFile, 2 => $stderrFile],
            $pipes,
        );

        self::assertIsResource($process);
        $exit = proc_close($process);
        rewind($stdoutFile);
        rewind($stderrFile);
        $stdout = stream_get_contents($stdoutFile);
        $stderr = stream_get_contents($stderrFile);
        fclose($stdoutFile);
        fclose($stderrFile);
        self::assertIsString($stdout);
        self::assertIsString($stderr);
        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    private static function temporaryPath(): string {
        $directory = sys_get_temp_dir();
        $suffix = bin2hex(random_bytes(8));
        return "{$directory}/openapi-to-psl-{$suffix}.php";
    }
}
