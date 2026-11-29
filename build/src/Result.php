<?php declare(strict_types=1);

namespace OpenApiToPsl;

use Closure;
use Throwable;



final readonly class Ok
{
    public true $ok;
    public null $error;

    public function __construct(public mixed $data) {
        $this->ok = true;
        $this->error = null;
    }
}

final readonly class Err
{
    public false $ok;
    public null $data;

    public function __construct(public mixed $error) {
        $this->ok = false;
        $this->data = null;
    }
}

final class Result
{
    public static function from(
        Closure $operation,
    ): mixed {
        try {
            $value = $operation();
            return new Ok($value);
        } catch (Throwable $error) {
            return new Err($error);
        }
    }
}
