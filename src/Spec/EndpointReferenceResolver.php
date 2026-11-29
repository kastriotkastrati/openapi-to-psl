<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use ArrayIterator;
use InfiniteIterator;
use OpenApiToPsl\{Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use Psl\Iter;
use Psl\Str;
use Psl\Str\Byte;
use Psl\Type;
use Psl\Vec;
use stdClass;

type EndpointComponentKind = 'parameters'|'requestBodies'|'responses';
type EndpointReferenceTarget = array{object: stdClass, pointer: string};

final readonly class EndpointReferenceResolver
{
    private const string COMPONENTS_POINTER = '/components';
    private const string FRAGMENT_BYTES = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~!$&'()*+,;=:@/?%";

    public function __construct(private ?stdClass $components) {}

    public function resolve(
        stdClass $object,
        EndpointComponentKind $kind,
        string $pointer,
    ): Result<stdClass, NonEmptyList<GenerationError>> {
        $current = ['object' => $object, 'pointer' => $pointer];
        $seen = [$pointer => true];
        $resolved = new Ok($object);
        $steps = new InfiniteIterator(new ArrayIterator([true]));
        Iter\any($steps, function () use (
            $kind,
            &$current,
            &$seen,
            &$resolved,
        ) {
            $next = $this->next($current, $kind);
            if (!$next->ok) {
                $resolved = $next;
                return true;
            }

            if ($next->data === null) {
                $resolved = new Ok($current['object']);
                return true;
            }

            $targetPointer = $next->data['pointer'];
            if (Iter\contains_key($seen, $targetPointer)) {
                $refPointer = JsonPointer::append($current['pointer'], '$ref');
                $resolved = self::failure(
                    'INVALID_ENDPOINT',
                    $refPointer,
                    "cyclic reference to `{$targetPointer}`",
                );

                return true;
            }

            $seen[$targetPointer] = true;
            $current = $next->data;
            return false;
        });

        return $resolved;
    }

    private function next(
        EndpointReferenceTarget $source,
        EndpointComponentKind $kind,
    ): Result<?EndpointReferenceTarget, NonEmptyList<GenerationError>> {
        $fields = get_object_vars($source['object']);
        if (!Iter\contains_key($fields, '$ref')) {
            return new Ok(null);
        }

        $refPointer = JsonPointer::append($source['pointer'], '$ref');
        $refType = Type\shape([
            '$ref' => Type\non_empty_string(),
        ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

        if (!$refType->matches($fields)) {
            return self::failure(
                'INVALID_ENDPOINT',
                $refPointer,
                'a reference must be a non-empty string',
            );
        }

        $name = self::targetName($fields['$ref'], $kind, $refPointer);
        if (!$name->ok) {
            return $name;
        }

        $componentsPointer = self::COMPONENTS_POINTER;
        $groupPointer = JsonPointer::append($componentsPointer, $kind);
        $targetPointer = JsonPointer::append($groupPointer, $name->data);
        $group = self::objectMember(
            $this->components,
            $kind,
            $componentsPointer,
        );

        if (!$group->ok) {
            return $group;
        }

        $entry = self::objectMember($group->data, $name->data, $groupPointer);
        if (!$entry->ok) {
            return $entry;
        }

        if ($entry->data === null) {
            return self::failure(
                'INVALID_ENDPOINT',
                $refPointer,
                "reference target `{$targetPointer}` does not exist",
            );
        }

        return new Ok(['object' => $entry->data, 'pointer' => $targetPointer]);
    }

    private static function objectMember(
        ?stdClass $object,
        string $key,
        string $pointer,
    ): Result<?stdClass, NonEmptyList<GenerationError>> {
        if ($object === null) {
            return new Ok(null);
        }

        $fields = get_object_vars($object);
        $type = Type\instance_of(stdClass::class);
        $parsed = Result::from(static fn() => array_key_exists($key, $fields)
            ? $type->assert($fields[$key])
            : null);

        if (!$parsed->ok) {
            $memberPointer = JsonPointer::append($pointer, $key);
            $error = ParseFailure::from(
                'INVALID_ENDPOINT',
                $memberPointer,
                $parsed->error,
            );

            return new Err([$error]);
        }

        return $parsed;
    }

    private static function targetName(
        NonEmptyString $ref,
        EndpointComponentKind $kind,
        string $pointer,
    ): Result<string, NonEmptyList<GenerationError>> {
        if (!Byte\starts_with($ref, '#')) {
            return self::failure(
                'UNSUPPORTED_ENDPOINT',
                $pointer,
                'external endpoint references are not supported',
            );
        }

        $fragment = Byte\strip_prefix($ref, '#');
        $uriBytes = strspn($fragment, self::FRAGMENT_BYTES);
        $percentChunks = Vec\drop(Byte\split($fragment, '%'), n: 1);
        $validPercent = Iter\all(
            $percentChunks,
            static fn($it) => (
                Byte\length($it) >= 2
                && ctype_xdigit(Byte\slice($it, 0, 2))
            ),
        );

        if ($uriBytes !== Byte\length($fragment) || !$validPercent) {
            return self::failure(
                'INVALID_ENDPOINT',
                $pointer,
                'malformed URI fragment in endpoint reference',
            );
        }

        $target = rawurldecode($fragment);
        $componentsPointer = self::COMPONENTS_POINTER;
        $prefix = "{$componentsPointer}/";
        $tail = Byte\strip_prefix($target, $prefix);
        $segments = Byte\split($tail, '/', limit: 3);
        if (
            !Str\is_utf8($target)
            || !Byte\starts_with($target, $prefix)
            || count($segments) !== 2
            || Str\is_empty($segments[0])
            || Str\is_empty($segments[1])
        ) {
            return self::failure(
                'INVALID_ENDPOINT',
                $pointer,
                "expected an endpoint reference of the form `#{$prefix}{$kind}/<name>`",
            );
        }

        $hasBadEscape = Iter\any($segments, static fn($it) => Byte\contains(
            strtr($it, ['~0' => '', '~1' => '']),
            '~',
        ));

        if ($hasBadEscape) {
            return self::failure(
                'INVALID_ENDPOINT',
                $pointer,
                'malformed JSON Pointer escape in endpoint reference',
            );
        }

        $targetKind = $segments[0];
        if ($targetKind !== $kind) {
            return self::failure(
                'UNSUPPORTED_ENDPOINT',
                $pointer,
                "expected a `{$kind}` component reference, got `{$targetKind}`",
            );
        }

        return new Ok(JsonPointer::unescape($segments[1]));
    }

    private static function failure(
        'INVALID_ENDPOINT'|'UNSUPPORTED_ENDPOINT' $code,
        string $pointer,
        string $reason,
    ): Err<NonEmptyList<GenerationError>> {
        return new Err([[
            'code' => $code,
            'pointer' => $pointer,
            'reason' => $reason,
        ]]);
    }
}
