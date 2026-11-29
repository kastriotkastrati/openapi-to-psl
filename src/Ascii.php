<?php declare(strict_types=1);

namespace OpenApiToPsl;

use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Vec;

final class Ascii
{
    private const string LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    private const string DIGITS = '0123456789';

    public static function isDigits(string $text): bool {
        $bytes = Byte\chunk($text);
        return (
            !Str\is_empty($text)
            && Iter\all($bytes, static fn($byte) => Byte\contains(
                self::DIGITS,
                $byte,
            ))
        );
    }

    public static function isIdentifier(
        string $text,
        string $leadingExtra,
        string $trailingExtra,
    ): bool {
        $bytes = Byte\chunk($text);
        $first = Iter\first($bytes);
        if ($first === null) {
            return false;
        }

        $letters = self::LETTERS;
        $digits = self::DIGITS;
        $leading = "{$letters}{$leadingExtra}";
        $trailing = "{$letters}{$digits}_{$trailingExtra}";
        $rest = Vec\drop($bytes, n: 1);
        return (
            Byte\contains($leading, $first)
            && Iter\all($rest, static fn($byte) => Byte\contains(
                $trailing,
                $byte,
            ))
        );
    }
}
