<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Domain\Exception;

use DomainException;
use Throwable;

class AdvertisementRequestNotPendingException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Only pending advertisement requests can be reviewed.', 0, $previous);
    }
}
