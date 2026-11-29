<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Err;
use OpenApiToPsl\Ok;
use OpenApiToPsl\Result;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ResultTest extends TestCase
{
    public function test_false_is_a_success_value(): void {
        $result = Result::from(static fn() => false);
        self::assertInstanceOf(Ok::class, $result);
        self::assertTrue($result->ok);
        self::assertFalse($result->data);
        self::assertNull($result->error);
    }

    public function test_a_thrown_exception_is_returned_unchanged(): void {
        $error = new RuntimeException('failed');
        $result = Result::from(static fn() => throw $error);
        self::assertInstanceOf(Err::class, $result);
        self::assertFalse($result->ok);
        self::assertNull($result->data);
        self::assertSame($error, $result->error);
    }
}
