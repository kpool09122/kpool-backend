<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Exception;

use Exception;
use Throwable;

class TopUpAmountOutOfRangeException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Top-up amount is outside the configured limits.', 0, $previous);
    }
}
