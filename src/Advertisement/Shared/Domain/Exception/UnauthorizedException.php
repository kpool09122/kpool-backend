<?php

declare(strict_types=1);

namespace Source\Advertisement\Shared\Domain\Exception;

use RuntimeException;
use Throwable;

class UnauthorizedException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Advertisement operation is not authorized.', 0, $previous);
    }
}
