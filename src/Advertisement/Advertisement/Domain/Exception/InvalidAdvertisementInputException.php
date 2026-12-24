<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

use InvalidArgumentException;
use Throwable;

class InvalidAdvertisementInputException extends InvalidArgumentException
{
    public function __construct(public readonly AdvertisementInputViolation $violation, ?Throwable $previous = null)
    {
        parent::__construct($violation->value, 0, $previous);
    }
}
