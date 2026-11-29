<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Err, Ok};
use type OpenApiToPsl\Generation\{Entry, Fragment};
use type OpenApiToPsl\{GenerationError, Result};
use PhpParser\Comment\Doc;
use PhpParser\Modifiers;
use PhpParser\Node\{
    Arg,
    DeclareItem,
    Identifier,
    Name,
    Param,
    UnionType,
    UseItem
};
use PhpParser\Node\Expr\{Assign, BooleanNot, ConstFetch, StaticCall, Variable};
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\{
    Class_,
    ClassMethod,
    Declare_,
    Expression,
    If_,
    Namespace_,
    Return_,
    Use_
};
use PhpParser\PrettyPrinter\Standard;
use Psl\Dict;
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Vec;

type ComponentMethod = array{entry: Entry, fragment: Fragment};
type EndpointMethod = array{method: string, coerce: bool, fragment: Fragment, recursive: bool};

final class EndpointsRenderer
{
    public static function render(
        string $namespace,
        List<ComponentMethod> $components,
        List<EndpointMethod> $endpoints,
    ): Result<string, NonEmptyList<GenerationError>> {
        $aliases = Vec\map($components, static function ($component) {
            $alias = $component['entry']['alias'];
            $type = $component['fragment']['doc'];
            return " * @psalm-type {$alias} = {$type}";
        });

        $public = Vec\map($endpoints, static function ($endpoint) {
            $fragment = $endpoint['fragment'];
            $type = $fragment['doc'];
            $alreadyNullable =
                $type === 'null' || Byte\ends_with($type, '|null');

            $returnType = $alreadyNullable ? $type : "{$type}|null";
            $helper = $endpoint['coerce'] ? 'coerceOrNull' : 'matchOrNull';
            $validator = new Variable('validator');
            $value = new Variable('value');
            $input = new Param($value, type: new Identifier('mixed'));
            $assignment = new Assign($validator, $fragment['expression']);
            $call = PhpCode::selfCall($helper, [$validator, $value]);
            $types = ['array', 'bool', 'float', 'int', 'string', 'null'];
            $returnTypes = Vec\map(
                $types,
                static fn($it) => new Identifier($it),
            );

            $nativeType = new UnionType($returnTypes);
            $guard = (static function () use ($endpoint, $value) {
                if (!$endpoint['recursive']) {
                    return [];
                }

                $accepted = new StaticCall(
                    new Name('OpenApiDeferredType'),
                    'hasFiniteInput',
                    [new Arg($value)],
                );

                $null = new ConstFetch(new Name('null'));
                return [new If_(
                    new BooleanNot($accepted),
                    ['stmts' => [new Return_($null)]],
                )];
            })();

            $statements = [
                ...$guard,
                new Expression($assignment),
                new Return_($call),
            ];

            $method = new ClassMethod($endpoint['method'], [
                'flags' => Modifiers::PUBLIC | Modifiers::STATIC,
                'params' => [$input],
                'returnType' => $nativeType,
                'stmts' => $statements,
            ]);

            $comment = new Doc("/** @return {$returnType} */");
            $method->setDocComment($comment);
            return $method;
        });

        $private = Vec\map($components, static function ($component) {
            $entry = $component['entry'];
            $fragment = $component['fragment'];
            $interface = new Name(['Type', 'TypeInterface']);
            $method = new ClassMethod($entry['method'], [
                'flags' => Modifiers::PRIVATE | Modifiers::STATIC,
                'returnType' => $interface,
                'stmts' => [new Return_($fragment['expression'])],
            ]);

            $comment = new Doc(
                "/** @return Type\\TypeInterface<{$entry['alias']}> */",
            );

            $method->setDocComment($comment);
            return $method;
        });

        $methods = Vec\concat($public, $private);
        $methodNames = Vec\map($methods, static fn($it) => $it->name->toString());
        $defined = Dict\from_keys($methodNames, static fn() => true);
        $calls = SelfCalls::names($methods);
        $external = Vec\filter(
            $calls,
            static fn($it) => !Iter\contains_key($defined, $it),
        );

        $required = Vec\unique_scalar($external);
        $runtime = self::runtimeMethods($required);
        if (!$runtime->ok) {
            return $runtime;
        }

        $bodies = Vec\concat($methods, $runtime->data);
        $runtimeClasses = PhpTemplateLoader::dependencies($bodies);
        if (!$runtimeClasses->ok) {
            return $runtimeClasses;
        }

        $class = new Class_('Endpoints', [
            'flags' => Modifiers::FINAL,
            'stmts' => $bodies,
        ]);

        if ($aliases !== []) {
            $docblock = Str\join(['/**', ...$aliases, ' */'], "\n");
            $comment = new Doc($docblock);
            $class->setDocComment($comment);
        }

        $type = new UseItem(new Name(['Psl', 'Type']));
        $imports = $bodies === [] ? [] : [new Use_([$type])];
        $name = new Name($namespace);
        $scope = new Namespace_($name, [
            ...$imports,
            $class,
            ...$runtimeClasses->data,
        ]);

        $strict = new DeclareItem('strict_types', new Int_(1));
        $declaration = new Declare_([$strict]);
        $printer = new Standard();
        $source = $printer->prettyPrintFile([$declaration, $scope]);
        return new Ok("{$source}\n");
    }

    private static function runtimeMethods(
        List<string> $required,
    ): Result<List<ClassMethod>, NonEmptyList<GenerationError>> {
        if ($required === []) {
            return new Ok([]);
        }

        $loaded = PhpTemplateLoader::load('EndpointHelpers');
        if (!$loaded->ok) {
            return $loaded;
        }

        $template = $loaded->data;
        $methods = Vec\map($required, $template->getMethod(...));
        $available = Vec\filter_nulls($methods);
        $isComplete = Iter\count($available) === Iter\count($required);
        if (!$isComplete) {
            return new Err([[
                'code' => 'INVALID_TEMPLATE',
                'pointer' => '/templates/EndpointHelpers.php',
                'reason' => 'one or more runtime methods are missing',
            ]]);
        }

        $private = Vec\map($available, static function ($method) {
            $copy = clone $method;
            $copy->flags = Modifiers::PRIVATE | Modifiers::STATIC;
            return $copy;
        });

        return new Ok($private);
    }
}
