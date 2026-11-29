<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok};
use type OpenApiToPsl\Generation\{Lowered, SchemaIndex};
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\{BooleanSchema, JsonPointer, SchemaNode};
use Psl\Iter;
use Psl\Str;
use Psl\Vec;

final class ObjectConverter
{
    private const List<string> CONSUMED = [
        'properties',
        'required',
        'additionalProperties',
    ];

    public static function convert(
        SchemaNode $node,
        SchemaIndex $index,
    ): Result<Lowered, NonEmptyList<GenerationError>> {
        $properties = $node->values['properties'];
        $required = $node->values['required'];
        $additional = $node->values['additionalProperties'];
        $propertyNames = Vec\map($properties, static fn($it) => $it['name']);
        $requiredPointer = JsonPointer::append($node->pointer, 'required');
        $requiredChecks = Vec\map_with_key($required, static function (
            $position,
            $name,
        ) use ($propertyNames, $requiredPointer) {
            $isDefined = Iter\contains($propertyNames, $name);
            if ($isDefined) {
                return null;
            }

            $pointer = JsonPointer::append($requiredPointer, "{$position}");
            return [
                'code' => 'UNDEFINED_REQUIRED_PROPERTY',
                'pointer' => $pointer,
                'property' => $name,
            ];
        });

        $undefined = Vec\filter_nulls($requiredChecks);
        $unsafe = Vec\flat_map($properties, static function ($property) {
            $name = $property['name'];
            $isSafe = PhpCode::isDocblockSafe($name);
            if ($isSafe) {
                return [];
            }

            $pointer = $property['schema']->pointer;
            return [[
                'code' => 'UNSAFE_PROPERTY_NAME',
                'pointer' => $pointer,
                'property' => $name,
            ]];
        });

        $structureErrors = Vec\concat($undefined, $unsafe);
        if ($structureErrors !== []) {
            return new Err($structureErrors);
        }

        $hasProperties = $properties !== [];
        if ($additional instanceof SchemaNode) {
            if ($hasProperties) {
                return new Err([[
                    'code' => 'PROPERTIES_WITH_ADDITIONAL_SCHEMA',
                    'pointer' => $additional->pointer,
                ]]);
            }

            $converted = SchemaConverter::convert($additional, $index);
            if (!$converted->ok) {
                return $converted;
            }

            $child = $converted->data;
            $fragment = [
                ...$child,
                'code' => "Type\\dict(Type\\array_key(), {$child['code']})",
                'doc' => "array<array-key, {$child['doc']}>",
            ];

            return new Ok([
                'fragment' => $fragment,
                'consumed' => self::CONSUMED,
            ]);
        }

        $isClosed = $additional instanceof BooleanSchema && !$additional->value;
        if (!$hasProperties) {
            $hasComposition = $node->values['compositions'] !== [];
            if ($hasComposition) {
                $fragment = $isClosed
                    ? PhpCode::fragment('Type\shape([])', 'array{}')
                    : PhpCode::fragment(
                        'Type\shape([], true)',
                        'array<array-key, mixed>',
                    );

                return new Ok([
                    'fragment' => $fragment,
                    'consumed' => self::CONSUMED,
                ]);
            }

            return new Err([[
                'code' => 'OBJECT_WITHOUT_PROPERTIES',
                'pointer' => $node->pointer,
            ]]);
        }

        $converted = Vec\map($properties, static function ($property) use (
            $index,
            $required,
        ) {
            $result = SchemaConverter::convert($property['schema'], $index);
            if (!$result->ok) {
                return $result;
            }

            $name = $property['name'];
            $child = $result->data;
            $key = var_export($name, return: true);
            $isRequired = Iter\contains($required, $name);
            $code = $isRequired
                ? $child['code']
                : PhpCode::call('Type\optional', $child['code']);

            $marker = $isRequired ? '' : '?';
            $entry = [
                ...$child,
                'code' => "{$key} => {$code}",
                'doc' => "'{$name}'{$marker}: {$child['doc']}",
            ];

            return new Ok($entry);
        });

        $collected = Diagnostics::collect($converted);
        if (!$collected->ok) {
            return $collected;
        }

        $entries = $collected->data;
        $close = $isClosed ? '])' : '], true)';
        $rest = $isClosed ? '' : ', ...';
        $docEntries = Vec\map($entries, static fn($it) => $it['doc']);
        $doc = Str\join($docEntries, ', ');
        $codeEntries = Vec\map($entries, static fn($it) => $it['code']);
        $code = PhpCode::block('Type\shape([', $codeEntries, $close);
        $refs = Vec\flat_map($entries, static fn($it) => $it['refs']);
        $warnings = Vec\flat_map($entries, static fn($it) => $it['warnings']);
        $helpers = Vec\flat_map($entries, static fn($it) => $it['helpers']);
        $fragment = [
            'code' => $code,
            'doc' => "array{{$doc}{$rest}}",
            'refs' => $refs,
            'warnings' => $warnings,
            'helpers' => $helpers,
        ];

        return new Ok(['fragment' => $fragment, 'consumed' => self::CONSUMED]);
    }
}
