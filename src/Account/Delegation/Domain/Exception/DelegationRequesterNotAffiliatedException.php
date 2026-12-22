<?php

declare(strict_types=1);

namespace Source\Account\Delegation\Domain\Exception;

use DomainException;
use Throwable;

class DelegationRequesterNotAffiliatedException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('The requesting account is not part of the affiliation.', 0, $previous);
    }
}
