<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Exception;

use Exception;
use Throwable;

class TopUpIdempotencyConflictException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Top-up key has different inputs.', 0, $previous);
    }
}
