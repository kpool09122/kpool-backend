<?php

declare(strict_types=1);

namespace Source\Monetization\Settlement\Domain\Exception;

use DomainException;
use Throwable;

class InvalidSettlementBatchStatusException extends DomainException
{
    public function __construct(
        string $message = 'The settlement batch status does not allow this operation.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
