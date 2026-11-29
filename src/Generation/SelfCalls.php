<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\{Identifier, Name};
use PhpParser\NodeFinder;
use Psl\Vec;

final class SelfCalls
{
    public static function names(Node|List<Node> $nodes): List<string> {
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

            return $isSelf ? $method->toString() : null;
        });

        return Vec\filter_nulls($names);
    }
}
