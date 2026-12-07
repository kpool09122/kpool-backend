<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Domain\Exception;

use RuntimeException;
use Throwable;

class PayoutAccountSynchronizationException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Unable to synchronize payout accounts.', 0, $previous);
    }
}
