<?php

declare(strict_types=1);

namespace Source\Monetization\Settlement\Domain\Exception;

use DomainException;
use Throwable;

class SettlementCurrencyMismatchException extends DomainException
{
    public function __construct(
        string $message = 'Settlement currencies must match.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
