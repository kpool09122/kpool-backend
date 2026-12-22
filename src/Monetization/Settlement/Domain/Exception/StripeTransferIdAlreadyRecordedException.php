<?php

declare(strict_types=1);

namespace Source\Monetization\Settlement\Domain\Exception;

use DomainException;
use Throwable;

class StripeTransferIdAlreadyRecordedException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Stripe transfer ID already recorded.', 0, $previous);
    }
}
