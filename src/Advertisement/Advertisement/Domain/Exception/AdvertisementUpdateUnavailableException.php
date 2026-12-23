<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

use DomainException;
use Throwable;

class AdvertisementUpdateUnavailableException extends DomainException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Only unpublished advertisements without pending review can be directly updated.', 0, $previous);
    }
}
