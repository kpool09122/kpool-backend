<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

use DomainException;
use Throwable;

class AdvertisementDeliveryControlUnavailableException extends DomainException
{
    public function __construct(
        ?Throwable $previous = null,
    ) {
        parent::__construct('Unpublished advertisements cannot use delivery controls.', 0, $previous);
    }
}
