<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use type OpenApiToPsl\Generation\Fragment;
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Type;
use Psl\Vec;

final class PhpCode
{
    private const string INDENT = '    ';

    public static function fragment(string $code, string $doc): Fragment {
        return [
            'code' => $code,
            'doc' => $doc,
            'refs' => [],
            'warnings' => [],
            'helpers' => [],
        ];
    }

    public static function nullable(Fragment $fragment): Fragment {
        $code = self::call('Type\nullable', $fragment['code']);
        return [
            ...$fragment,
            'code' => $code,
            'doc' => "{$fragment['doc']}|null",
        ];
    }

    public static function call(string $function, string $argument): string {
        return "{$function}({$argument})";
    }

    public static function block(
        string $open,
        List<string> $items,
        string $close,
    ): string {
        $lines = Vec\map($items, static fn($it) => self::indent("{$it},"));
        $body = Str\join($lines, "\n");
        return "{$open}\n{$body}\n{$close}";
    }

    public static function indent(string $code): string {
        $indent = self::INDENT;
        $indented = Byte\replace($code, "\n", "\n{$indent}");
        return "{$indent}{$indented}";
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
