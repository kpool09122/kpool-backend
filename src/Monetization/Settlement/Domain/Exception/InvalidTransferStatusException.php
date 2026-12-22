<?php

declare(strict_types=1);

namespace Source\Monetization\Settlement\Domain\Exception;

use DomainException;
use Throwable;

class InvalidTransferStatusException extends DomainException
{
    public function __construct(
        string $message = 'The transfer status does not allow this operation.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
