<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Exception;

use Exception;
use Throwable;

class TopUpConfigurationException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Top-up amount limits are not configured.', 0, $previous);
    }
}
