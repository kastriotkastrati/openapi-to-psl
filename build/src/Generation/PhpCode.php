<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;


use PhpParser\BuilderFactory;
use PhpParser\Node\{ArrayItem, Expr, Name};
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Type;

final class PhpCode
{
    public static function fragment(Expr $expression, string $doc): mixed {
        return [
            'expression' => $expression,
            'doc' => $doc,
            'refs' => [],
            'warnings' => [],
            'helpers' => [],
        ];
    }

    public static function nullable(mixed $fragment): mixed {
        $expression = self::typeCall('nullable', [$fragment['expression']]);
        return [
            ...$fragment,
            'expression' => $expression,
            'doc' => "{$fragment['doc']}|null",
        ];
    }

    public static function typeCall(
        string $function,
        array $args,
    ): Expr\FuncCall {
        $factory = new BuilderFactory();
        $name = new Name(['Type', $function]);
        return $factory->funcCall($name, $args);
    }

    public static function selfCall(
        string $method,
        array $args,
    ): Expr\StaticCall {
        $factory = new BuilderFactory();
        return $factory->staticCall('self', $method, $args);
    }

    public static function shape(
        array $items,
        string $kind,
    ): Expr\FuncCall {
        $fields = new Expr\Array_($items);
        if ($kind === 'closed') {
            return self::typeCall('shape', [$fields]);
        }

        return self::typeCall('shape', [$fields, true]);
    }

    public static function literalDoc(string|int|float|bool $value): string {
        if (Type\string()->matches($value)) {
            return "'{$value}'";
        }

        return var_export($value, return: true);
    }

    public static function isDocblockSafe(string $text): bool {
        if (!Str\is_utf8($text) || Byte\contains($text, '*/')) {
            return false;
        }

        return Iter\all(Byte\chunk($text), static function ($byte) {
            $value = Byte\ord($byte);
            return (
                $value >= 0x20
                && $value !== 0x7F
                && $byte !== "'"
                && $byte !== '\\'
            );
        });
    }
}
