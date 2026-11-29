<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Diagnostics, Err, Ok};
use type OpenApiToPsl\Generation\{Lowered, SchemaIndex};
use type OpenApiToPsl\{GenerationError, Result};
use OpenApiToPsl\Spec\{BooleanSchema, JsonPointer, SchemaNode};
use PhpParser\Node\{ArrayItem, Expr, Name};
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
        $declared = $node->values['properties'];
        $required = $node->values['required'];
        $additional = $node->values['additionalProperties'];
        $propertyNames = Vec\map($declared, static fn($it) => $it['name']);
        $requiredPointer = JsonPointer::append($node->pointer, 'required');
        $missing = Vec\filter(
            $required,
            static fn($name) => !Iter\contains($propertyNames, $name),
        );

        $extra = $additional === null
            ? new BooleanSchema($requiredPointer, true)
            : $additional;

        $requiredEntries = Vec\map($missing, static fn($name) => [
            'name' => $name,
            'schema' => $extra,
        ]);

        $properties = [...$declared, ...$requiredEntries];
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

        if ($unsafe !== []) {
            return new Err($unsafe);
        }

        $hasProperties = $properties !== [];
        $additionalFragment = null;
        if ($additional instanceof SchemaNode) {
            $converted = SchemaConverter::descend($additional, $index);
            if (!$converted->ok) {
                return $converted;
            }

            $additionalFragment = $converted->data;
        }

        if (!$hasProperties && $additionalFragment !== null) {
            $keyType = PhpCode::typeCall('array_key', []);
            $expression = PhpCode::typeCall('dict', [
                $keyType,
                $additionalFragment['expression'],
            ]);

            $fragment = [
                ...$additionalFragment,
                'expression' => $expression,
                'doc' => "array<array-key, {$additionalFragment['doc']}>",
            ];

            return new Ok([
                'fragment' => $fragment,
                'consumed' => self::CONSUMED,
            ]);
        }

        $isClosed = $additional instanceof BooleanSchema && !$additional->value;
        $shapeKind = $isClosed ? 'closed' : 'open';
        if (!$hasProperties) {
            $expression = PhpCode::shape([], $shapeKind);
            $doc = $isClosed ? 'array{}' : 'array<array-key, mixed>';
            $fragment = PhpCode::fragment($expression, $doc);
            return new Ok([
                'fragment' => $fragment,
                'consumed' => self::CONSUMED,
            ]);
        }

        $converted = Vec\map($properties, static function ($property) use (
            $index,
            $required,
        ) {
            $result = SchemaConverter::descend($property['schema'], $index);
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
        $warnings = Vec\flat_map($entries, static fn($it) => $it['warnings']);
        $fragment = [
            'expression' => $expression,
            'doc' => "array{{$doc}{$rest}}",
            'warnings' => $warnings,
        ];

        if ($additionalFragment !== null) {
            $names = Vec\map(
                $properties,
                static fn($it) => new ArrayItem(
                    new Expr\ConstFetch(new Name('true')),
                    new String_($it['name']),
                ),
            );

            $dictionary = PhpCode::typeCall('dict', [
                PhpCode::typeCall('array_key', []),
                $additionalFragment['expression'],
            ]);

            $factory = new \PhpParser\BuilderFactory();
            $fragment = [
                'expression' => $factory->new('OpenApiAdditionalPropertiesType', [
                    $expression,
                    new Expr\Array_($names),
                    $dictionary,
                ]),
                'doc' => "array{{$doc}, ...<array-key, {$additionalFragment['doc']}>}",
                'warnings' => [
                    ...$warnings,
                    ...$additionalFragment['warnings'],
                ],
            ];
        }

        return new Ok(['fragment' => $fragment, 'consumed' => self::CONSUMED]);
    }
}
