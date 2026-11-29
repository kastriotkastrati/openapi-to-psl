<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use type OpenApiToPsl\GenerationError;
use Psl\Dict;
use Psl\Iter;
use Psl\Vec;

type SchemaReference = array{name: string, descended: bool};
type GraphNode = array{pointer: string, refs: List<SchemaReference>};

final class SchemaCycles
{
    public static function errors(
        array<string, GraphNode> $graph,
    ): List<GenerationError> {
        // Only these edges can return to a schema without consuming input.
        $sameInstance = Dict\map($graph, static function ($node) {
            $refs = Vec\filter(
                $node['refs'],
                static fn($it) => !$it['descended'],
            );

            return [...$node, 'refs' => $refs];
        });

        $reach = self::reachability($sameInstance);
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

    public static function deferredReferences(
        array<string, GraphNode> $graph,
    ): array<string, NonEmptyList<string>> {
        $reach = self::reachability($graph);
        $deferred = Vec\map_with_key($graph, static function (
            $source,
            $node,
        ) use ($reach) {
            $targets = Vec\flat_map($node['refs'], static function ($ref) use (
                $source,
                $reach,
            ) {
                $target = $ref['name'];
                if (!array_key_exists($target, $reach)) {
                    return [];
                }

                $isRecursive =
                    $ref['descended']
                    && Iter\contains_key($reach[$target]['reachable'], $source);

                return $isRecursive ? [$target] : [];
            });

            return $targets === [] ? null : [$source, $targets];
        });

        return Dict\from_entries(Vec\filter_nulls($deferred));
    }

    private static function reachability(
        array<string, GraphNode> $graph,
    ): array<string, array{pointer: string, reachable: array<string, true>}> {
        return Dict\map($graph, static function ($node) use ($graph) {
            $refs = Vec\map($node['refs'], static fn($it) => $it['name']);
            $reachable = self::dependencies($graph, $refs);
            return ['pointer' => $node['pointer'], 'reachable' => $reachable];
        });
    }

    public static function dependencies(
        array<string, GraphNode> $graph,
        List<string> $roots,
    ): array<string, true> {
        $initial = self::set($roots);
        return self::reachable($graph, $roots, $initial);
    }

    private static function reachable(
        array<string, GraphNode> $graph,
        List<string> $frontier,
        array<string, true> $seen,
    ): array<string, true> {
        $candidates = Vec\flat_map($frontier, static fn($name) => (
            array_key_exists($name, $graph)
                ? Vec\map($graph[$name]['refs'], static fn($it) => $it['name'])
                : []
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

    private static function set(List<string> $names): array<string, true> {
        return Dict\from_keys($names, static fn() => true);
    }
}
