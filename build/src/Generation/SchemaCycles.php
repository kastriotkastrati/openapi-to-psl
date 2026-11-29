<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;


use Psl\Dict;
use Psl\Iter;
use Psl\Vec;



final class SchemaCycles
{
    public static function errors(
        array $graph,
    ): array {
        $reach = Dict\map($graph, static function ($node) use ($graph) {
            $refs = $node['refs'];
            $reachable = self::dependencies($graph, $refs);
            return ['pointer' => $node['pointer'], 'reachable' => $reachable];
        });

        $errors = Vec\map_with_key($reach, static function ($name, $node) use (
            $reach,
        ) {
            $reachable = $node['reachable'];
            $isRecursive = Iter\contains_key($reachable, $name);
            if (!$isRecursive) {
                return null;
            }

            $peers = Dict\filter_with_key(
                $reach,
                static fn($other, $peer) => (
                    $other !== $name
                    && Iter\contains_key($reachable, $other)
                    && Iter\contains_key($peer['reachable'], $name)
                ),
            );

            $others = Vec\keys($peers);
            return [
                'code' => 'RECURSIVE_SCHEMA',
                'pointer' => $node['pointer'],
                'cycle' => [$name, ...$others],
            ];
        });

        return Vec\filter_nulls($errors);
    }

    public static function dependencies(
        array $graph,
        array $roots,
    ): array {
        $initial = self::set($roots);
        return self::reachable($graph, $roots, $initial);
    }

    private static function reachable(
        array $graph,
        array $frontier,
        array $seen,
    ): array {
        $candidates = Vec\flat_map($frontier, static fn($name) => (
            array_key_exists($name, $graph) ? $graph[$name]['refs'] : []
        ));

        $unseen = Vec\filter(
            $candidates,
            static fn($name) => !Iter\contains_key($seen, $name),
        );

        $next = Vec\unique_scalar($unseen);
        $hasMore = $next !== [];
        if (!$hasMore) {
            return $seen;
        }

        $newlySeen = self::set($next);
        $allSeen = Dict\merge($seen, $newlySeen);
        return self::reachable($graph, $next, $allSeen);
    }

    private static function set(array $names): array {
        return Dict\from_keys($names, static fn() => true);
    }
}
