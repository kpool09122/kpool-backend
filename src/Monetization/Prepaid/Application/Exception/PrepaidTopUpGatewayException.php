<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Exception;

use Exception;
use Throwable;

class PrepaidTopUpGatewayException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Payment provider is temporarily unavailable.', 0, $previous);
    }
}
