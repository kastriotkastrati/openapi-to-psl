<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\{Identifier, Name};
use PhpParser\NodeFinder;
use Psl\Vec;



final class SelfCalls
{
    public const string DESCENDED = 'schemaInstanceDescended';

    public static function names(Node|array $nodes): array {
        return Vec\map(
            self::references($nodes),
            static fn($it) => $it['method'],
        );
    }

    public static function references(Node|array $nodes): array {
        $finder = new NodeFinder();
        $calls = $finder->findInstanceOf($nodes, StaticCall::class);
        $names = Vec\map($calls, static function ($call) {
            $class = $call->class;
            $method = $call->name;
            if (!$class instanceof Name || !$method instanceof Identifier) {
                return null;
            }

            $isSelf =
                $class->isUnqualified() && $class->toLowerString() === 'self';

            if (!$isSelf) {
                return null;
            }

            return [
                'method' => $method->toString(),
                'descended' => $call->getAttribute(self::DESCENDED) === true,
            ];
        });

        return Vec\filter_nulls($names);
    }
}
