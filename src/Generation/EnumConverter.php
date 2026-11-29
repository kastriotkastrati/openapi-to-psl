<?php declare(strict_types=1);

namespace OpenApiToPsl\Generation;

use OpenApiToPsl\{Err, Ok};
use type OpenApiToPsl\Generation\Lowered;
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\EnumValue;
use OpenApiToPsl\Spec\{JsonPointer, SchemaNode};
use Psl\Iter;
use Psl\Str;
use Psl\Type;
use Psl\Vec;

final class EnumConverter
{
    public static function convert(
        SchemaNode $node,
        NonEmptyList<EnumValue> $enum,
    ): Result<Lowered, NonEmptyList<GenerationError>> {
        $types = $node->values['types'];
        $nonNullTypes = Vec\filter($types, static fn($it) => $it !== 'null');
        $hasManyTypes = count($nonNullTypes) > 1;
        if ($hasManyTypes) {
            $error = TypeConverter::unsupportedType($node);
            return new Err([$error]);
        }

        $type = Iter\first($nonNullTypes);
        $enumPointer = JsonPointer::append($node->pointer, 'enum');
        $validation = Vec\map_with_key($enum, static function (
            $position,
            $value,
        ) use ($type, $enumPointer) {
            $pointer = JsonPointer::append($enumPointer, "{$position}");
            return self::valueError($value, $type, $pointer);
        });

        $valueErrors = Vec\filter_nulls($validation);
        if ($valueErrors !== []) {
            return new Err($valueErrors);
        }

        $nonNullValues = Vec\filter_nulls($enum);
        $literals = Vec\unique_scalar($nonNullValues);
        $consumed = ['enum', 'type', 'nullable'];
        if ($literals === []) {
            $expression = PhpCode::typeCall('null', []);
            $fragment = PhpCode::fragment($expression, 'null');
            return new Ok(['fragment' => $fragment, 'consumed' => $consumed]);
        }

        $first = PhpCode::typeCall('literal_scalar', [$literals[0]]);
        $rest = Vec\drop($literals, n: 1);
        $alternatives = Vec\map($rest, static fn($it) => PhpCode::typeCall('literal_scalar', [
            $it,
        ]));

        $docLiterals = Vec\map($literals, PhpCode::literalDoc(...));
        $docs = Str\join($docLiterals, '|');
        $expression = $alternatives === []
            ? $first
            : PhpCode::typeCall('union', [$first, ...$alternatives]);

        $fragment = PhpCode::fragment($expression, $docs);
        $isNullable =
            TypeConverter::isNullable($node) || Iter\contains($enum, null);

        $output = $isNullable ? PhpCode::nullable($fragment) : $fragment;
        return new Ok(['fragment' => $output, 'consumed' => $consumed]);
    }

    private static function valueError(
        EnumValue $value,
        ?string $type,
        string $pointer,
    ): ?GenerationError {
        $isNonFinite = Type\float()->matches($value) && !is_finite($value);
        if ($isNonFinite) {
            return ['code' => 'NON_FINITE_ENUM_VALUE', 'pointer' => $pointer];
        }

        $isUnsafe =
            Type\string()->matches($value) && !PhpCode::isDocblockSafe($value);

        if ($isUnsafe) {
            return ['code' => 'UNSAFE_ENUM_VALUE', 'pointer' => $pointer];
        }

        $matchesType =
            $value === null
            || $type === null
            || match ($type) {
                'string' => Type\string()->matches($value),
                'integer' => Type\int()->matches($value),
                'number' => Type\num()->matches($value),
                'boolean' => Type\bool()->matches($value),
                default => false,
            };

        if (!$matchesType) {
            return ['code' => 'ENUM_TYPE_MISMATCH', 'pointer' => $pointer];
        }

        return null;
    }
}
