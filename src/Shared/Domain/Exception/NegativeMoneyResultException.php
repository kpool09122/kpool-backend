<?php

declare(strict_types=1);

namespace Source\Shared\Domain\Exception;

use DomainException;
use Throwable;

class NegativeMoneyResultException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Resulting amount cannot be negative.', 0, $previous);
    }
}
