<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use OpenApiToPsl\{Ascii, Diagnostics, Err, Ok, Result};
use type OpenApiToPsl\{GenerationError, Result};
use Psl\Dict;
use Psl\Iter;
use Psl\Str\Byte;
use Psl\Type;
use Psl\Vec;
use stdClass;
use Throwable;

type EndpointValidator = array{
    method: string,
    coerce: bool,
    pointer: string,
    schema: SchemaNode|BooleanSchema,
};

final class EndpointParser
{
    private const string PATHS_POINTER = '/paths';
    private const string JSON_MEDIA_TYPE = 'application/json';
    private const string APPLICATION_PREFIX = 'application/';
    private const string JSON_SUFFIX = '+json';
    private const string MEDIA_TOKEN_ALPHANUMERIC = 'abcdefghijklmnopqrstuvwxyz0123456789';
    private const string MEDIA_TOKEN_PUNCTUATION = "!#$%&'+-.^_`|~";
    private const List<string> HTTP_METHODS = [
        'get',
        'put',
        'post',
        'delete',
        'options',
        'head',
        'patch',
        'trace',
    ];

    public function __construct(
        private readonly SchemaParser $schemas,
        private readonly EndpointReferenceResolver $references,
    ) {}

    public function parse(
        stdClass $paths,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $fields = get_object_vars($paths);
        $entries = Dict\filter_keys(
            $fields,
            static fn($key) => !Byte\starts_with("{$key}", 'x-'),
        );

        $objectType = Type\instance_of(stdClass::class);
        $parsed = Vec\map_with_key($entries, function ($key, $raw) use (
            $objectType,
        ) {
            $path = "{$key}";
            $pointer = JsonPointer::append(self::PATHS_POINTER, $path);
            $isPath = Byte\starts_with($path, '/');
            if (!$isPath) {
                return self::invalid($pointer, 'a path must start with `/`');
            }

            $pathItem = Result::from(static fn() => $objectType->assert($raw));
            if (!$pathItem->ok) {
                return self::malformed($pointer, $pathItem->error);
            }

            return $this->parsePath($pathItem->data, $path, $pointer);
        });

        return self::flatten($parsed);
    }

    private function parsePath(
        stdClass $pathItem,
        string $path,
        string $pathPointer,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $fields = get_object_vars($pathItem);
        $hasReference = Iter\contains_key($fields, '$ref');
        if ($hasReference) {
            $pointer = JsonPointer::append($pathPointer, '$ref');
            return new Err([[
                'code' => 'UNSUPPORTED_ENDPOINT',
                'pointer' => $pointer,
                'reason' => 'path item references are not supported',
            ]]);
        }

        $operations = Dict\filter_keys($fields, static fn($key) => Iter\contains(
            self::HTTP_METHODS,
            $key,
        ));

        $objectType = Type\instance_of(stdClass::class);
        $parsed = Vec\map_with_key($operations, function (
            $method,
            $raw,
        ) use ($objectType, $pathItem, $path, $pathPointer) {
            $pointer = JsonPointer::append($pathPointer, "{$method}");
            $operation = Result::from(static fn() => $objectType->assert($raw));
            if (!$operation->ok) {
                return self::malformed($pointer, $operation->error);
            }

            return $this->parseOperation([
                'path' => $path,
                'pathItem' => $pathItem,
                'operation' => $operation->data,
                'pathPointer' => $pathPointer,
                'operationPointer' => $pointer,
            ], "{$method}");
        });

        return self::flatten($parsed);
    }

    private function parseOperation(
        array{
            path: string,
            pathItem: stdClass,
            operation: stdClass,
            pathPointer: string,
            operationPointer: string,
        } $input,
        string $method,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $operation = $input['operation'];
        $operationPointer = $input['operationPointer'];
        $fields = get_object_vars($operation);
        $idType = Type\shape([
            'operationId' => Type\nullish(Type\string()),
        ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

        $identifier = Result::from(static fn() => $idType->assert($fields));
        if (!$identifier->ok) {
            return self::malformed($operationPointer, $identifier->error);
        }

        $operationId = $identifier->data['operationId'];
        if ($operationId === null) {
            $operationId = "{$method}/{$input['path']}";
        }

        $name = Byte\capitalize($operationId);
        if (!Ascii::isIdentifier(
            $operationId,
            leadingExtra: '',
            trailingExtra: '',
        )) {
            $words = preg_split(
                '/[^a-zA-Z0-9_]+/',
                $operationId,
                flags: PREG_SPLIT_NO_EMPTY,
            );

            if ($words === false || $words === []) {
                $idPointer = JsonPointer::append(
                    $operationPointer,
                    'operationId',
                );

                return self::invalid(
                    $idPointer,
                    'an operation ID needs an ASCII letter, digit or underscore',
                );
            }

            $name = implode('', Vec\map($words, Byte\capitalize(...)));
        }

        $prefix = "validate{$name}";
        $parameterParser = new ParameterParser(
            $this->schemas,
            $this->references,
        );

        $parameters = $parameterParser->parse([...$input, 'prefix' => $prefix]);
        $request = $this->parseRequest($operation, $operationPointer, $prefix);
        $responses = $this->parseResponses(
            $operation,
            $operationPointer,
            $prefix,
        );

        return self::flatten([$parameters, $request, $responses]);
    }

    private function parseRequest(
        stdClass $operation,
        string $operationPointer,
        string $prefix,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $request = self::objectField(
            $operation,
            'requestBody',
            $operationPointer,
        );

        if (!$request->ok) {
            return $request;
        }

        $body = $request->data;
        if ($body === null) {
            return new Ok([]);
        }

        $pointer = JsonPointer::append($operationPointer, 'requestBody');
        return $this->parseBody([
            'kind' => 'request',
            'body' => $body,
            'pointer' => $pointer,
            'method' => "{$prefix}RequestBody",
        ]);
    }

    private function parseResponses(
        stdClass $operation,
        string $operationPointer,
        string $prefix,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $responses = self::objectField(
            $operation,
            'responses',
            $operationPointer,
        );

        if (!$responses->ok) {
            return $responses;
        }

        $responseMap = $responses->data;
        if ($responseMap === null) {
            return new Ok([]);
        }

        $responsesPointer = JsonPointer::append($operationPointer, 'responses');
        $fields = get_object_vars($responseMap);
        $entries = Dict\filter_keys(
            $fields,
            static fn($key) => !Byte\starts_with("{$key}", 'x-'),
        );

        $objectType = Type\instance_of(stdClass::class);
        $parsed = Vec\map_with_key($entries, function ($key, $raw) use (
            $objectType,
            $responsesPointer,
            $prefix,
        ) {
            $status = "{$key}";
            $pointer = JsonPointer::append($responsesPointer, $status);
            $isDefault = $status === 'default';
            $isStatus = self::isResponseStatus($status);
            if (!$isDefault && !$isStatus) {
                return self::invalid(
                    $pointer,
                    'use `default`, a status code (100–599) or a range (1XX–5XX)',
                );
            }

            $response = Result::from(static fn() => $objectType->assert($raw));
            if (!$response->ok) {
                return self::malformed($pointer, $response->error);
            }

            $suffix = $isDefault ? 'Default' : $status;
            return $this->parseBody([
                'kind' => 'response',
                'body' => $response->data,
                'pointer' => $pointer,
                'method' => "{$prefix}Response{$suffix}Body",
            ]);
        });

        return self::flatten($parsed);
    }

    private static function isResponseStatus(string $status): bool {
        if (Byte\length($status) !== 3) {
            return false;
        }

        $first = Byte\slice($status, 0, 1);
        $suffix = Byte\slice($status, 1);
        return (
            Byte\contains('12345', $first)
            && ($suffix === 'XX' || Ascii::isDigits($suffix))
        );
    }

    private function parseBody(
        array{
            kind: 'request'|'response',
            body: stdClass,
            pointer: string,
            method: string,
        } $input,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $pointer = $input['pointer'];
        $kind = $input['kind'] === 'request' ? 'requestBodies' : 'responses';
        $resolved = $this->references->resolve($input['body'], $kind, $pointer);
        if (!$resolved->ok) {
            return $resolved;
        }

        $body = $resolved->data;
        $content = self::objectField($body, 'content', $pointer);
        if (!$content->ok) {
            return $content;
        }

        $contentMap = $content->data;
        $contentPointer = JsonPointer::append($pointer, 'content');
        if ($contentMap === null) {
            return (
                $input['kind'] === 'request'
                    ? self::invalid(
                        $contentPointer,
                        'a request body needs `content`',
                    )
                    : new Ok([])
            );
        }

        $contentFields = get_object_vars($contentMap);
        $entries = Dict\filter_keys($contentFields, static fn($key) => self::isJsonMediaType(Byte\lowercase(
            "{$key}",
        )));

        $isSingleRepresentation = count($entries) === 1;
        $legacyMethod = $input['method'];
        $objectType = Type\instance_of(stdClass::class);
        $parsed = Vec\map_with_key($entries, function ($key, $raw) use (
            $contentPointer,
            $isSingleRepresentation,
            $legacyMethod,
            $objectType,
        ) {
            $mediaPointer = JsonPointer::append($contentPointer, "{$key}");
            $media = Result::from(static fn() => $objectType->assert($raw));
            if (!$media->ok) {
                return self::malformed($mediaPointer, $media->error);
            }

            $mediaType = Byte\lowercase("{$key}");
            $isCanonical = $mediaType === self::JSON_MEDIA_TYPE;
            $keepsLegacyName = $isSingleRepresentation || $isCanonical;
            $method = $keepsLegacyName
                ? $legacyMethod
                : self::mediaMethod($legacyMethod, $mediaType);

            return $this->parseMedia($media->data, $mediaPointer, $method);
        });

        return self::flatten($parsed);
    }

    private static function isJsonMediaType(string $mediaType): bool {
        $isCanonical = $mediaType === self::JSON_MEDIA_TYPE;
        if ($isCanonical) {
            return true;
        }

        $isApplication = Byte\starts_with($mediaType, self::APPLICATION_PREFIX);
        $hasJsonSuffix = Byte\ends_with($mediaType, self::JSON_SUFFIX);
        if (!$isApplication || !$hasJsonSuffix) {
            return false;
        }

        $subtype = Byte\strip_prefix($mediaType, self::APPLICATION_PREFIX);
        $stem = Byte\strip_suffix($subtype, self::JSON_SUFFIX);
        $alphanumeric = self::MEDIA_TOKEN_ALPHANUMERIC;
        $punctuation = self::MEDIA_TOKEN_PUNCTUATION;
        $tokenBytes = "{$alphanumeric}{$punctuation}";
        return $stem !== ''
        && Iter\all(Byte\chunk($stem), static fn($byte) => Byte\contains(
            $tokenBytes,
            $byte,
        ));
    }

    private static function mediaMethod(
        string $legacyMethod,
        string $mediaType,
    ): string {
        $punctuation = self::MEDIA_TOKEN_PUNCTUATION;
        $separators = "/{$punctuation}";
        $capitalized = Byte\capitalize_words($mediaType, $separators);
        $replacements = Dict\from_keys(
            Byte\chunk($separators),
            static fn($_) => '',
        );

        $variant = Byte\replace_every($capitalized, $replacements);
        $prefix = Byte\strip_suffix($legacyMethod, 'Body');
        return "{$prefix}{$variant}Body";
    }

    private function parseMedia(
        stdClass $mediaObject,
        string $mediaPointer,
        string $method,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $schemaPointer = JsonPointer::append($mediaPointer, 'schema');
        $mediaFields = get_object_vars($mediaObject);
        if (!array_key_exists('schema', $mediaFields)) {
            return new Ok([]);
        }

        $objectType = Type\instance_of(stdClass::class);
        $schemaType = Type\union($objectType, Type\bool());
        $mediaType = Type\shape([
            'schema' => $schemaType,
        ], SchemaParser::ALLOW_UNKNOWN_FIELDS);

        $parsed = Result::from(static fn() => $mediaType->assert($mediaFields));
        if (!$parsed->ok) {
            return self::malformed($mediaPointer, $parsed->error);
        }

        $rawSchema = $parsed->data['schema'];
        $schema = $this->schemas->parseSchema($rawSchema, $schemaPointer);
        if (!$schema->ok) {
            return $schema;
        }

        return new Ok([[
            'method' => "{$method}",
            'coerce' => false,
            'pointer' => $schemaPointer,
            'schema' => $schema->data,
        ]]);
    }

    private static function objectField(
        stdClass $object,
        string $field,
        string $pointer,
    ): Result<?stdClass, NonEmptyList<GenerationError>> {
        $fields = get_object_vars($object);
        $selected = Dict\select_keys($fields, [$field]);
        $objectType = Type\instance_of(stdClass::class);
        $fieldType = Type\dict(Type\string(), $objectType);
        $parsed = Result::from(static fn() => $fieldType->assert($selected));
        if (!$parsed->ok) {
            return self::malformed($pointer, $parsed->error);
        }

        $value = Iter\first($parsed->data);
        return new Ok($value);
    }

    private static function malformed(
        string $pointer,
        Throwable $exception,
    ): Err<NonEmptyList<GenerationError>> {
        $error = ParseFailure::from('INVALID_ENDPOINT', $pointer, $exception);
        return new Err([$error]);
    }

    private static function invalid(
        string $pointer,
        string $reason,
    ): Err<NonEmptyList<GenerationError>> {
        return new Err([[
            'code' => 'INVALID_ENDPOINT',
            'pointer' => $pointer,
            'reason' => $reason,
        ]]);
    }

    private static function flatten(
        List<Result<List<EndpointValidator>, NonEmptyList<GenerationError>>> $results,
    ): Result<List<EndpointValidator>, NonEmptyList<GenerationError>> {
        $collected = Diagnostics::collect($results);
        if (!$collected->ok) {
            return $collected;
        }

        $validators = Vec\flatten($collected->data);
        return new Ok($validators);
    }
}
