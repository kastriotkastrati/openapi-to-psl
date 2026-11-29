<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok};
use type OpenApiToPsl\Generation\{Lowered, SchemaIndex};
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\{BooleanSchema, SchemaNode};
use PhpParser\BuilderHelpers;
use Psl\Iter;
use Psl\Str;
use Psl\Vec;

final class TupleConverter
{
    public static function convert(
        NonEmptyList<SchemaNode|BooleanSchema> $prefix,
        SchemaNode|BooleanSchema|null $items,
        SchemaIndex $index,
    ): Result<Lowered, NonEmptyList<GenerationError>> {
        $positions = Vec\map($prefix, static fn($it) => SchemaConverter::descend(
            $it,
            $index,
        ));

        $tail = (static function () use ($items, $index) {
            if ($items instanceof SchemaNode) {
                return SchemaConverter::descend($items, $index);
            }

            if ($items instanceof BooleanSchema && !$items->value) {
                return new Ok(null);
            }

            $expression = PhpCode::typeCall('mixed', []);
            return new Ok(PhpCode::fragment($expression, 'mixed'));
        })();

        $converted = Diagnostics::collect($positions);
        if (!$converted->ok) {
            $tailErrors = $tail->ok ? [] : $tail->error;
            return new Err([...$converted->error, ...$tailErrors]);
        }

        if (!$tail->ok) {
            return $tail;
        }

        $prefixEntries = $converted->data;
        $tailEntry = $tail->data;
        $entries = $tailEntry === null
            ? $prefixEntries
            : [...$prefixEntries, $tailEntry];

        $validators = Vec\map($entries, static fn($it) => $it['expression']);
        $expression = PhpCode::selfCall('tuple', [
            BuilderHelpers::normalizeValue($validators),
            $tailEntry === null ? 'closed' : 'repeat-last',
        ]);

        $docs = Vec\unique(Vec\map($entries, static fn($it) => $it['doc']));
        $allowsMixed = Iter\contains($docs, 'mixed');
        $doc = $allowsMixed ? 'mixed' : Str\join($docs, '|');
        $warnings = Vec\flat_map($entries, static fn($it) => $it['warnings']);
        $fragment = [
            'expression' => $expression,
            'doc' => "list<{$doc}>",
            'warnings' => $warnings,
        ];

        return new Ok([
            'fragment' => $fragment,
            'consumed' => ['prefixItems', 'items'],
        ]);
    }
}
