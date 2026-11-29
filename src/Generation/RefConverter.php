<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Err, Ok};
use type OpenApiToPsl\Generation\{Lowered, SchemaIndex};
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\{JsonPointer, SchemaNode};
use PhpParser\Node\{Arg, Name, VariadicPlaceholder};
use PhpParser\Node\Expr\New_;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Vec;

final class RefConverter
{
    private const string SCHEMAS_PREFIX = '/components/schemas/';

    public static function convert(
        SchemaNode $node,
        string $ref,
        SchemaIndex $index,
    ): Result<Lowered, NonEmptyList<GenerationError>> {
        $siblings = Vec\flat_map(
            $node->keywords,
            static function ($keyword) use ($node) {
                $isAllowed =
                    $keyword === '$ref'
                    || $keyword === 'const'
                    || SchemaConverter::isAnnotation($keyword);

                if ($isAllowed) {
                    return [];
                }

                $pointer = JsonPointer::append($node->pointer, $keyword);
                return [[
                    'code' => 'REF_WITH_SIBLING',
                    'pointer' => $pointer,
                    'keyword' => $keyword,
                ]];
            },
        );

        if ($siblings !== []) {
            return new Err($siblings);
        }

        $refPointer = JsonPointer::append($node->pointer, '$ref');
        $encodedTarget = Byte\strip_prefix($ref, '#');
        $target = rawurldecode($encodedTarget);
        $segment = Byte\strip_prefix($target, self::SCHEMAS_PREFIX);
        $isSchemaRef =
            Byte\starts_with($ref, '#')
            && Byte\starts_with($target, self::SCHEMAS_PREFIX)
            && !Str\is_empty($segment)
            && !Byte\contains($segment, '/');

        if (!$isSchemaRef) {
            return new Err([[
                'code' => 'UNSUPPORTED_REF',
                'pointer' => $refPointer,
                'ref' => $ref,
            ]]);
        }

        $name = JsonPointer::unescape($segment);
        $entries = $index['entries'];
        if (!array_key_exists($name, $entries)) {
            return new Err([[
                'code' => 'UNKNOWN_REF',
                'pointer' => $refPointer,
                'ref' => $ref,
                'name' => $name,
            ]]);
        }

        $entry = $entries[$name];
        $call = PhpCode::selfCall($entry['method'], []);
        $call->setAttribute(SelfCalls::DESCENDED, $index['descended']);
        $deferredDocs = $index['deferredDocs'];
        $deferredDoc = array_key_exists($name, $deferredDocs)
            ? $deferredDocs[$name]
            : null;

        $fragment = (static function () use (
            $index,
            $deferredDoc,
            $entry,
            $call,
        ) {
            if (!$index['descended'] || $deferredDoc === null) {
                return PhpCode::fragment($call, $entry['alias']);
            }

            $call->args = [new VariadicPlaceholder()];
            $expression = new New_(new Name('OpenApiDeferredType'), [new Arg(
                $call,
            )]);

            return PhpCode::fragment($expression, $deferredDoc);
        })();

        return new Ok(['fragment' => $fragment, 'consumed' => ['$ref']]);
    }
}
