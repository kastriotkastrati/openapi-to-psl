<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok};



use Psl\Str;
use Psl\Vec;



final class CompositionConverter
{
    public static function convert(
        mixed $composition,
        mixed $index,
    ): mixed {
        $schemas = $composition['schemas'];
        $first = SchemaConverter::convert($schemas[0], $index);
        $tail = Vec\drop($schemas, n: 1);
        $results = Vec\map($tail, static fn($schema) => SchemaConverter::convert(
            $schema,
            $index,
        ));

        $rest = Diagnostics::collect($results);
        if (!$first->ok) {
            $moreErrors = $rest->ok ? [] : $rest->error;
            return new Err([...$first->error, ...$moreErrors]);
        }

        if (!$rest->ok) {
            return $rest;
        }

        $branches = [$first->data, ...$rest->data];
        $fragment = self::combine($composition['keyword'], $branches);
        return new Ok($fragment);
    }

    public static function combine(
        mixed $keyword,
        array $branches,
    ): mixed {
        $first = $branches[0];
        $hasOneBranch = count($branches) === 1;
        if ($hasOneBranch) {
            return $first;
        }

        $function = match ($keyword) {
            'anyOf' => 'Type\union',
            'oneOf' => 'self::oneOf',
            'allOf' => 'self::allOf',
        };

        $codes = Vec\map($branches, static fn($it) => $it['code']);
        $docs = Vec\map($branches, static fn($it) => $it['doc']);
        $uniqueDocs = Vec\unique($docs);
        $code = PhpCode::block("{$function}(", $codes, ')');
        $doc = $keyword === 'allOf'
            ? $first['doc']
            : Str\join($uniqueDocs, '|');

        $refs = Vec\flat_map($branches, static fn($it) => $it['refs']);
        $warnings = Vec\flat_map($branches, static fn($it) => $it['warnings']);
        $nested = Vec\flat_map($branches, static fn($it) => $it['helpers']);
        $helpers = $keyword === 'anyOf' ? $nested : [$keyword, ...$nested];
        return [
            'code' => $code,
            'doc' => $doc,
            'refs' => $refs,
            'warnings' => $warnings,
            'helpers' => $helpers,
        ];
    }
}
