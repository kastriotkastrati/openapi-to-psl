<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use type OpenApiToPsl\Generation\{Entry, Fragment};
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Vec;

final class EndpointsRenderer
{
    public static function render(
        string $namespace,
        List<array{entry: Entry, fragment: Fragment}> $components,
        List<array{method: string, coerce: bool, fragment: Fragment}> $endpoints,
    ): string {
        $aliases = Vec\map($components, static function ($method) {
            $alias = $method['entry']['alias'];
            $type = $method['fragment']['doc'];
            return " * @psalm-type {$alias} = {$type}";
        });

        $docblock = $aliases === [] ? [] : ['/**', ...$aliases, ' */'];
        $public = Vec\map($endpoints, static function ($it) {
            $method = $it['method'];
            $fragment = $it['fragment'];
            $type = $fragment['doc'];
            $alreadyNullable =
                $type === 'null' || Byte\ends_with($type, '|null');

            $returnType = $alreadyNullable ? $type : "{$type}|null";
            $code = Byte\replace($fragment['code'], "\n", "\n        ");
            $validation = $it['coerce']
                ? ['        return self::coerceOrNull($validator, $value);']
                : [
                    '        if (!$validator->matches($value)) {',
                    '            return null;',
                    '        }',
                    '',
                    '        return $value;',
                ];

            $lines = [
                "    /** @return {$returnType} */",
                "    public static function {$method}(",
                '        mixed $value,',
                '    ): array|bool|float|int|string|null {',
                "        \$validator = {$code};",
                '',
                ...$validation,
                '    }',
            ];

            return Str\join($lines, "\n");
        });

        $private = Vec\map($components, static function ($it) {
            $method = $it['entry']['method'];
            $type = $it['entry']['alias'];
            $code = Byte\replace($it['fragment']['code'], "\n", "\n        ");
            $lines = [
                "    /** @return Type\\TypeInterface<{$type}> */",
                "    private static function {$method}(): Type\\TypeInterface {",
                "        return {$code};",
                '    }',
            ];

            return Str\join($lines, "\n");
        });

        $needsCoercion = Iter\any($endpoints, static fn($it) => $it['coerce']);
        $coercion = <<<'PHP'
                /**
                 * @template T
                 * @param Type\TypeInterface<T> $validator
                 * @return T|null
                 */
                private static function coerceOrNull(
                    Type\TypeInterface $validator,
                    mixed $value,
                ): mixed {
                    try {
                        return $validator->coerce($value);
                    } catch (Type\Exception\CoercionException) {
                        return null;
                    }
                }
            PHP;

        $methods = Vec\concat($components, $endpoints);
        $helpers = Vec\flat_map(
            $methods,
            static fn($it) => $it['fragment']['helpers'],
        );

        $uniqueHelpers = Vec\unique($helpers);
        $composition = Vec\map($uniqueHelpers, CompositionSupport::method(...));
        $typeDeclaration = $uniqueHelpers === []
            ? []
            : ['', CompositionSupport::typeDeclaration()];

        $support = $needsCoercion ? [$coercion] : [];
        $bodies = Vec\concat($public, $private, $support, $composition);
        $classBody = $bodies === [] ? [] : [Str\join($bodies, "\n\n")];
        $imports = $bodies === [] ? [] : ['use Psl\Type;', ''];
        $lines = [
            '<?php declare(strict_types=1);',
            '',
            "namespace {$namespace};",
            '',
            ...$imports,
            ...$docblock,
            'final class Endpoints',
            '{',
            ...$classBody,
            '}',
            ...$typeDeclaration,
            '',
        ];

        return Str\join($lines, "\n");
    }
}
