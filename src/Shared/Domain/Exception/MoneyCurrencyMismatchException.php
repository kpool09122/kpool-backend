<?php

declare(strict_types=1);

namespace Source\Shared\Domain\Exception;

use DomainException;
use Throwable;

class MoneyCurrencyMismatchException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Currency mismatch.', 0, $previous);
    }
}
