<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok};
use type OpenApiToPsl\Generation\{Lowered, SchemaIndex};
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\{BooleanSchema, JsonPointer, SchemaNode};
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Scalar\String_;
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
            $keyType = PhpCode::typeCall('array_key', []);
            $expression = PhpCode::typeCall('dict', [
                $keyType,
                $child['expression'],
            ]);

            $fragment = [
                ...$child,
                'expression' => $expression,
                'doc' => "array<array-key, {$child['doc']}>",
            ];

            return new Ok([
                'fragment' => $fragment,
                'consumed' => self::CONSUMED,
            ]);
        }

        $isClosed = $additional instanceof BooleanSchema && !$additional->value;
        $shapeKind = $isClosed ? 'closed' : 'open';
        if (!$hasProperties) {
            $hasComposition = $node->values['compositions'] !== [];
            if ($hasComposition) {
                $expression = PhpCode::shape([], $shapeKind);
                $doc = $isClosed ? 'array{}' : 'array<array-key, mixed>';
                $fragment = PhpCode::fragment($expression, $doc);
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
            $key = new String_($name);
            $isRequired = Iter\contains($required, $name);
            $expression = $isRequired
                ? $child['expression']
                : PhpCode::typeCall('optional', [$child['expression']]);

            $item = new ArrayItem($expression, $key);
            $marker = $isRequired ? '' : '?';
            $entry = [
                ...$child,
                'expression' => $item,
                'doc' => "'{$name}'{$marker}: {$child['doc']}",
            ];

            return new Ok($entry);
        });

        $collected = Diagnostics::collect($converted);
        if (!$collected->ok) {
            return $collected;
        }

        $entries = $collected->data;
        $rest = $isClosed ? '' : ', ...';
        $docEntries = Vec\map($entries, static fn($it) => $it['doc']);
        $doc = Str\join($docEntries, ', ');
        $items = Vec\map($entries, static fn($it) => $it['expression']);
        $expression = PhpCode::shape($items, $shapeKind);
        $refs = Vec\flat_map($entries, static fn($it) => $it['refs']);
        $warnings = Vec\flat_map($entries, static fn($it) => $it['warnings']);
        $helpers = Vec\flat_map($entries, static fn($it) => $it['helpers']);
        $fragment = [
            'expression' => $expression,
            'doc' => "array{{$doc}{$rest}}",
            'refs' => $refs,
            'warnings' => $warnings,
            'helpers' => $helpers,
        ];

        return new Ok(['fragment' => $fragment, 'consumed' => self::CONSUMED]);
    }
}
