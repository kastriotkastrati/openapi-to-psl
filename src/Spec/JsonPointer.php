<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use Psl\Str\Byte;

final class JsonPointer
{
    public static function append(string $pointer, string $segment): string {
        $escaped = Byte\replace_every($segment, ['~' => '~0', '/' => '~1']);
        return "{$pointer}/{$escaped}";
    }

    public static function unescape(string $segment): string {
        return Byte\replace_every($segment, ['~1' => '/', '~0' => '~']);
    }
}
