<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

final class RuntimeTemplate
{
    public static function load(
        'EndpointHelpers'|'OpenApiCompositionType' $name,
    ): Result<Class_, NonEmptyList<GenerationError>> {
        $directory = __DIR__;
        $path = "{$directory}/Template/{$name}.php";
        $pointer = "/templates/{$name}.php";
        $isReadable = is_readable($path);
        if (!$isReadable) {
            return self::invalid($pointer, 'cannot read template');
        }

        $source = file_get_contents($path);
        if ($source === false) {
            return self::invalid($pointer, 'cannot read template');
        }

        $factory = new ParserFactory();
        $parser = $factory->createForNewestSupportedVersion();
        $parsed = Result::from(static fn() => $parser->parse($source));
        if (!$parsed->ok) {
            $reason = $parsed->error->getMessage();
            return self::invalid($pointer, $reason);
        }

        $nodes = $parsed->data;
        if ($nodes === null) {
            return self::invalid($pointer, 'empty PHP template');
        }

        $finder = new NodeFinder();
        $class = $finder->findFirstInstanceOf($nodes, Class_::class);
        if ($class === null || $class->name?->toString() !== $name) {
            return self::invalid($pointer, "expected class {$name}");
        }

        return new Ok($class);
    }

    private static function invalid(
        string $pointer,
        string $reason,
    ): Err<NonEmptyList<GenerationError>> {
        return new Err([[
            'code' => 'INVALID_TEMPLATE',
            'pointer' => $pointer,
            'reason' => $reason,
        ]]);
    }
}
