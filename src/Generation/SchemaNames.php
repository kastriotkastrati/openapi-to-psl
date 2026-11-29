<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Ascii, Diagnostics, Err, Ok};
use type OpenApiToPsl\Generation\Entry;
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\NamedSchema;
use Psl\Dict;
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Vec;

final class SchemaNames
{
    private const List<string> RESERVED_ALIASES = [
        'array',
        'bool',
        'callable',
        'empty',
        'false',
        'float',
        'int',
        'iterable',
        'list',
        'mixed',
        'never',
        'null',
        'object',
        'parent',
        'self',
        'static',
        'string',
        'true',
        'void',
    ];

    public static function entries(
        List<NamedSchema> $schemas,
    ): Result<List<Entry>, NonEmptyList<GenerationError>> {
        $identified = Vec\map($schemas, self::identify(...));
        $named = Diagnostics::collect($identified);
        if (!$named->ok) {
            return $named;
        }

        $entries = $named->data;
        $groups = Dict\group_by($entries, static fn($it) => Byte\lowercase(
            $it['method'],
        ));

        $collisions = Vec\flat_map($groups, static function ($group) {
            $first = Iter\first($group);
            if ($first === null) {
                return [];
            }

            $duplicates = Vec\drop($group, n: 1);
            return Vec\map($duplicates, static fn($it) => [
                'code' => 'SCHEMA_NAME_COLLISION',
                'pointer' => $it['schema']->pointer,
                'name' => $it['name'],
                'collidesWith' => $first['name'],
                'method' => $it['method'],
            ]);
        });

        if ($collisions !== []) {
            return new Err($collisions);
        }

        return $named;
    }

    private static function identify(
        NamedSchema $named,
    ): Result<Entry, NonEmptyList<GenerationError>> {
        $name = $named['name'];
        $schema = $named['schema'];
        $isValidName = Ascii::isIdentifier(
            $name,
            leadingExtra: '',
            trailingExtra: '.-',
        );

        if (!$isValidName) {
            return new Err([[
                'code' => 'INVALID_SCHEMA_NAME',
                'pointer' => $schema->pointer,
                'name' => $name,
            ]]);
        }

        $normalized = Byte\replace_every($name, ['.' => '_', '-' => '_']);
        $words = Byte\split($normalized, '_');
        $capitalized = Vec\map($words, Byte\capitalize(...));
        $alias = Str\join($capitalized, '');
        $lowercaseAlias = Byte\lowercase($alias);
        $isReserved = Iter\contains(self::RESERVED_ALIASES, $lowercaseAlias);
        if ($isReserved) {
            return new Err([[
                'code' => 'RESERVED_SCHEMA_NAME',
                'pointer' => $schema->pointer,
                'name' => $name,
            ]]);
        }

        $method = "component{$alias}Schema";
        return new Ok([
            'name' => $name,
            'schema' => $schema,
            'method' => $method,
            'alias' => $alias,
        ]);
    }
}
