<?php

declare(strict_types=1);

namespace Source\Monetization\Settlement\Domain\Exception;

use DomainException;
use Throwable;

class SettlementThresholdNotConfiguredException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Threshold is not configured.', 0, $previous);
    }
}
