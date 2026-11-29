<?php declare(strict_types=1);

namespace OpenApiToPsl\Spec;

use type OpenApiToPsl\GenerationError;
use Psl\Iter;
use Psl\Str\Byte;
use Psl\Type\Exception\AssertException;
use Throwable;

final class ParseFailure
{
    public static function from(
        'INVALID_DOCUMENT'|'INVALID_SCHEMA'|'INVALID_ENDPOINT' $code,
        string $pointer,
        Throwable $exception,
    ): GenerationError {
        if (!$exception instanceof AssertException) {
            $reason = $exception->getMessage();
            return [
                'code' => $code,
                'pointer' => $pointer,
                'reason' => $reason,
            ];
        }

        $paths = $exception->getPaths();
        $failingPointer = Iter\reduce(
            $paths,
            JsonPointer::append(...),
            $pointer,
        );

        $cause = self::innermost($exception);
        $expectedType = $cause->getExpectedType();
        $actualType = $exception->getFirstFailingActualType();
        $expected = self::jsonName($expectedType);
        $actual = self::jsonName($actualType);
        return [
            'code' => $code,
            'pointer' => $failingPointer,
            'reason' => "expected {$expected}, got {$actual}",
        ];
    }

    private static function innermost(
        AssertException $exception,
    ): AssertException {
        $previous = $exception->getPrevious();
        if (!$previous instanceof AssertException) {
            return $exception;
        }

        return self::innermost($previous);
    }

    private static function jsonName(string $type): string {
        return Byte\replace($type, 'stdClass', 'object');
    }
}
