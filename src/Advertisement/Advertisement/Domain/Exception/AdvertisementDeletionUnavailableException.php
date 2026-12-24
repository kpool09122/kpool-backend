<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

use DomainException;
use Throwable;

class AdvertisementDeletionUnavailableException extends DomainException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Only unpublished advertisements without request references can be deleted.', 0, $previous);
    }
}
