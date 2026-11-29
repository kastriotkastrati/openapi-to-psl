<?php declare(strict_types=1);

namespace OpenApiToPsl;

use Closure;
use Throwable;

type Result<T, E = null> = Ok<T>|Err<E>;

final readonly class Ok<+T>
{
    public true $ok;
    public null $error;

    public function __construct(public T $data) {
        $this->ok = true;
        $this->error = null;
    }
}

final readonly class Err<+E>
{
    public false $ok;
    public null $data;

    public function __construct(public E $error) {
        $this->ok = false;
        $this->data = null;
    }
}

final class Result
{
    public static function from<T>(
        Closure(): T $operation,
    ): Result<T, Throwable> {
        try {
            $value = $operation();
            return new Ok($value);
        } catch (Throwable $error) {
            return new Err($error);
        }
    }
}
