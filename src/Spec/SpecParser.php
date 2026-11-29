<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Ascii, Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use type OpenApiToPsl\Spec\{EndpointValidator, NamedSchema};
use Psl\Str\Byte;
use Psl\Type;
use stdClass;
use Symfony\Component\Yaml\Yaml;

type ParsedSpec = array{
    schemas: List<NamedSchema>,
    validators: List<EndpointValidator>,
};

final class SpecParser
{
    private const int JSON_DEPTH = 512;
    private const string COMPONENTS_POINTER = '/components';
    private const string SCHEMAS_POINTER = '/components/schemas';

    public static function parse(
        string $contents,
        'json'|'yaml' $format,
    ): Result<ParsedSpec, NonEmptyList<GenerationError>> {
        $decoded = match ($format) {
            'json' => Result::from(static fn() => json_decode(
                $contents,
                associative: false,
                depth: self::JSON_DEPTH,
                flags: JSON_THROW_ON_ERROR,
            )),
            'yaml' => Result::from(
                static fn() => Yaml::parse(
                    $contents,
                    Yaml::PARSE_OBJECT_FOR_MAP
                    | Yaml::PARSE_DATETIME
                    | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE,
                ),
            ),
        };

        if (!$decoded->ok) {
            $error = ParseFailure::from(
                'INVALID_DOCUMENT',
                '',
                $decoded->error,
            );

            return new Err([$error]);
        }

        $objectType = Type\instance_of(stdClass::class);
        $versionType = Type\string();
        $documentType = Type\shape([
            'openapi' => Type\nullish($versionType),
            'components' => Type\nullish($objectType),
            'paths' => Type\optional($objectType),
        ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

        $document = Result::from(static function () use (
            $decoded,
            $objectType,
            $documentType,
        ) {
            $object = $objectType->assert($decoded->data);
            $values = get_object_vars($object);
            return $documentType->assert($values);
        });

        if (!$document->ok) {
            $error = ParseFailure::from(
                'INVALID_DOCUMENT',
                '',
                $document->error,
            );

            return new Err([$error]);
        }

        $fields = $document->data;
        $isSwagger = array_key_exists('swagger', $fields);
        if ($isSwagger) {
            return new Err([[
                'code' => 'SWAGGER_DOCUMENT',
                'pointer' => '/swagger',
            ]]);
        }

        $version = $fields['openapi'];
        if ($version === null) {
            return new Err([['code' => 'MISSING_VERSION', 'pointer' => '']]);
        }

        if (!self::isSupportedVersion($version)) {
            return new Err([[
                'code' => 'UNSUPPORTED_VERSION',
                'pointer' => '/openapi',
                'version' => $version,
            ]]);
        }

        $isOpenApi30 = Byte\starts_with($version, '3.0.');
        $dialect = $isOpenApi30 ? '3.0' : '3.1';
        $schemaParser = new SchemaParser(
            $dialect,
            fromYaml: $format === 'yaml',
        );

        $components = $fields['components'];
        $schemas = (static function () use (
            $components,
            $objectType,
            $schemaParser,
        ) {
            if ($components === null) {
                return new Ok([]);
            }

            $componentsType = Type\shape([
                'schemas' => Type\nullish($objectType),
            ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

            $componentValues = get_object_vars($components);
            $componentFields = Result::from(
                static fn() => $componentsType->assert($componentValues),
            );

            if (!$componentFields->ok) {
                $error = ParseFailure::from(
                    'INVALID_DOCUMENT',
                    self::COMPONENTS_POINTER,
                    $componentFields->error,
                );

                return new Err([$error]);
            }

            $named = $componentFields->data['schemas'];
            return (
                $named === null
                    ? new Ok([])
                    : $schemaParser->parseNamed($named, self::SCHEMAS_POINTER)
            );
        })();

        if (!$schemas->ok) {
            return $schemas;
        }

        $paths = array_key_exists('paths', $fields) ? $fields['paths'] : null;
        $references = new EndpointReferenceResolver($components);
        $endpointParser = new EndpointParser($schemaParser, $references);
        $validators = $paths === null
            ? new Ok([])
            : $endpointParser->parse($paths);

        if (!$validators->ok) {
            return $validators;
        }

        return new Ok([
            'schemas' => $schemas->data,
            'validators' => $validators->data,
        ]);
    }

    private static function isSupportedVersion(string $version): bool {
        $parts = Byte\split($version, '.');
        $text = Type\string();
        $versionParts = Type\shape([$text, $text, $text]);
        if (!$versionParts->matches($parts)) {
            return false;
        }

        $major = $parts[0];
        $minor = $parts[1];
        $patch = $parts[2];
        return $major === '3'
        && ($minor === '0' || $minor === '1')
        && Ascii::isDigits($patch);
    }
}
