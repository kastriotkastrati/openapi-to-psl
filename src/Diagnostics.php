<?php declare(strict_types=1);

namespace OpenApiToPsl;

use type OpenApiToPsl\Result;
use Psl\Str;
use Psl\Vec;

type GenerationError = array{
        code: 'INVALID_DOCUMENT'|'INVALID_SCHEMA'
            |'INVALID_ENDPOINT'|'UNSUPPORTED_ENDPOINT'|'INVALID_TEMPLATE',
        pointer: string,
        reason: string,
    }
    | array{code: 'UNSUPPORTED_VERSION', pointer: string, version: string}
    | array{
        code: 'UNSUPPORTED_KEYWORD'|'REF_WITH_SIBLING',
        pointer: string,
        keyword: string,
    }
    | array{code: 'UNSUPPORTED_REF', pointer: string, ref: string}
    | array{code: 'UNKNOWN_REF', pointer: string, ref: string, name: string}
    | array{code: 'UNSUPPORTED_TYPE', pointer: string, type: string}
    | array{
        code: 'RECURSIVE_SCHEMA',
        pointer: string,
        cycle: NonEmptyList<string>,
    }
    | array{
        code: 'INVALID_NAMESPACE'|'INVALID_SCHEMA_NAME'|'RESERVED_SCHEMA_NAME',
        pointer: string,
        name: string,
    }
    | array{
        code: 'SCHEMA_NAME_COLLISION',
        pointer: string,
        name: string,
        collidesWith: string,
        method: string,
    }
    | array{
        code: 'UNDEFINED_REQUIRED_PROPERTY'|'UNSAFE_PROPERTY_NAME',
        pointer: string,
        property: string,
    }
    | array{
        code: 'SWAGGER_DOCUMENT'
            |'MISSING_VERSION'
            |'MISSING_TYPE'
            |'MISSING_ITEMS'
            |'OBJECT_WITHOUT_PROPERTIES'
            |'PROPERTIES_WITH_ADDITIONAL_SCHEMA'
            |'BOOLEAN_SCHEMA'
            |'NON_FINITE_ENUM_VALUE'
            |'UNSAFE_ENUM_VALUE'
            |'ENUM_TYPE_MISMATCH',
        pointer: string,
    };
type GenerationWarning = array{
    code: 'UNCHECKED_KEYWORD',
    pointer: string,
    keyword: string,
};

final class Diagnostics
{
    private const string UNSAFE_TEXT = "`'`, `\\`, `*/` or a control character";

    public static function errorsOf<T>(
        List<Result<T, NonEmptyList<GenerationError>>> $results,
    ): List<GenerationError> {
        return Vec\flat_map($results, static fn($result) => (
            $result->ok ? [] : $result->error
        ));
    }

    public static function collect<T>(
        List<Result<T, NonEmptyList<GenerationError>>> $results,
    ): Result<List<T>, NonEmptyList<GenerationError>> {
        $errors = self::errorsOf($results);
        if ($errors !== []) {
            return new Err($errors);
        }

        $values = Vec\flat_map($results, static fn($result) => (
            $result->ok ? [$result->data] : []
        ));

        return new Ok($values);
    }

    public static function errorLine(GenerationError $error): string {
        $unsafeText = self::UNSAFE_TEXT;
        $message = match ($error['code']) {
            'INVALID_DOCUMENT'
                => "the document cannot be read: {$error['reason']}",
            'INVALID_SCHEMA' => "the schema is malformed: {$error['reason']}",
            'INVALID_ENDPOINT'
                => "the endpoint is malformed: {$error['reason']}",
            'UNSUPPORTED_ENDPOINT' => $error['reason'],
            'INVALID_TEMPLATE'
                => "could not load runtime template: {$error['reason']}",
            'UNSUPPORTED_VERSION'
                => "OpenAPI `{$error['version']}` is not supported; use 3.0.x or 3.1.x",
            'SWAGGER_DOCUMENT'
                => 'Swagger 2.0 documents are not supported; convert the document to OpenAPI 3.0 or 3.1',
            'MISSING_VERSION' => 'the document has no `openapi` version',
            'UNSUPPORTED_KEYWORD'
                => "`{$error['keyword']}` is not supported yet",
            'REF_WITH_SIBLING'
                => "`{$error['keyword']}` next to `\$ref` is not supported",
            'UNSUPPORTED_REF'
                => "`{$error['ref']}` is not supported; only `#/components/schemas/<name>` references are",
            'UNKNOWN_REF'
                => "`{$error['ref']}` refers to the schema `{$error['name']}`, which does not exist",
            'UNSUPPORTED_TYPE'
                => "the type `{$error['type']}` is not supported",
            'RECURSIVE_SCHEMA' => self::recursionMessage($error['cycle']),
            'INVALID_NAMESPACE' => "`{$error['name']}` is not a PHP namespace",
            'INVALID_SCHEMA_NAME'
                => "the schema name `{$error['name']}` cannot become a method name; it must start with a letter and contain only letters, digits, `.`, `-` and `_`",
            'RESERVED_SCHEMA_NAME'
                => "the schema name `{$error['name']}` becomes a type alias that Mago reads as a built-in type",
            'SCHEMA_NAME_COLLISION'
                => "the schema names `{$error['collidesWith']}` and `{$error['name']}` both become the method `{$error['method']}()`",
            'UNDEFINED_REQUIRED_PROPERTY'
                => "the required property `{$error['property']}` is not defined in `properties`",
            'UNSAFE_PROPERTY_NAME'
                => "the property name `{$error['property']}` cannot be written in a docblock; it contains {$unsafeText}",
            'MISSING_TYPE' => 'the schema has no `type`, `enum` or `$ref`',
            'MISSING_ITEMS' => 'an array schema needs `items`',
            'OBJECT_WITHOUT_PROPERTIES'
                => 'an object schema needs `properties` or a schema in `additionalProperties`',
            'PROPERTIES_WITH_ADDITIONAL_SCHEMA'
                => '`properties` together with a schema in `additionalProperties` is not supported yet',
            'BOOLEAN_SCHEMA'
                => 'a boolean schema is only supported as `additionalProperties`',
            'NON_FINITE_ENUM_VALUE' => 'an enum value must be a finite number',
            'UNSAFE_ENUM_VALUE'
                => "the enum value cannot be written in a docblock; it contains {$unsafeText}",
            'ENUM_TYPE_MISMATCH'
                => 'the enum value does not match the schema\'s `type`',
        };

        return self::line(
            "error[{$error['code']}]",
            $error['pointer'],
            $message,
        );
    }

    public static function warningLine(GenerationWarning $warning): string {
        $message = "`{$warning['keyword']}` is not checked by the generated type";
        return self::line(
            "warning[{$warning['code']}]",
            $warning['pointer'],
            $message,
        );
    }

    private static function recursionMessage(NonEmptyList<string> $cycle): string {
        $names = Str\join($cycle, '`, `');
        return "the schema is recursive through `{$names}`, and PSL has no lazy type to build it with";
    }

    private static function line(
        string $label,
        string $pointer,
        string $message,
    ): string {
        $isRoot = Str\is_empty($pointer);
        $location = $isRoot ? '' : " {$pointer}";
        $line = "{$label}{$location}: {$message}";
        return addcslashes($line, characters: "\0..\37\177");
    }
}
