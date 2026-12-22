<?php

declare(strict_types=1);

namespace Source\Monetization\Settlement\Domain\Exception;

use DomainException;
use Throwable;

class SettlementFeeExceedsGrossAmountException extends DomainException
{
    public function __construct(
        string $message = 'Fee cannot exceed gross amount.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
