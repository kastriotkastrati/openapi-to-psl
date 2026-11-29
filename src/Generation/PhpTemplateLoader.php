<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\{Class_, ClassMethod};
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Psl\Iter;
use Psl\Vec;

type RuntimeClass = 'OpenApiAdditionalPropertiesType'
    |'OpenApiCompositionType'
    |'OpenApiDeferredType'
    |'OpenApiLengthType'
    |'OpenApiNotType'
    |'OpenApiNumericConstraintsType'
    |'OpenApiTupleType';

/** Parses PHP templates so the generator can embed their code and PHPDoc. */
final class PhpTemplateLoader
{
    private const List<RuntimeClass> EMBEDDED = [
        'OpenApiAdditionalPropertiesType',
        'OpenApiCompositionType',
        'OpenApiDeferredType',
        'OpenApiLengthType',
        'OpenApiNotType',
        'OpenApiNumericConstraintsType',
        'OpenApiTupleType',
    ];

    public static function dependencies(
        List<ClassMethod> $methods,
    ): Result<List<Class_>, NonEmptyList<GenerationError>> {
        $finder = new NodeFinder();
        $constructors = $finder->findInstanceOf($methods, New_::class);
        $classes = Vec\map($constructors, static function ($node) {
            $name = $node->class;
            return $name instanceof Name ? $name->toString() : null;
        });

        $required = Vec\filter(self::EMBEDDED, static fn($name) => Iter\contains(
            $classes,
            $name,
        ));

        $templates = Vec\map($required, self::load(...));
        return Diagnostics::collect($templates);
    }

    public static function load(
        'EndpointHelpers'|RuntimeClass $name,
    ): Result<Class_, NonEmptyList<GenerationError>> {
        $directory = __DIR__;
        $path = "{$directory}/PhpTemplate/{$name}.php";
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
