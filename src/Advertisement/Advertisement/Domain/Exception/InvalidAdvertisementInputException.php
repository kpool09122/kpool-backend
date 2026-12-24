<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

use InvalidArgumentException;

class InvalidAdvertisementInputException extends InvalidArgumentException
{
    public function __construct(public readonly AdvertisementInputViolation $violation)
    {
        parent::__construct($violation->value);
    }
}
