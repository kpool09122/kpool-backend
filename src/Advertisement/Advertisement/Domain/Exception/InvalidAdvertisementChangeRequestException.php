<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

use DomainException;
use Throwable;

class InvalidAdvertisementChangeRequestException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Only an approved change request for this advertisement, account and Wiki can be applied.', 0, $previous);
    }
}
