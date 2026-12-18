<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Domain\ValueObject;

use InvalidArgumentException;
use Source\Shared\Domain\ValueObject\Foundation\StringBaseValue;

class RejectionReason extends StringBaseValue
{
    public function __construct(string $value)
    {
        parent::__construct($value);
        $this->validate($value);
    }

    protected function validate(string $value): void
    {
        if (trim($value) === '' || mb_strlen($value) > 1000) {
            throw new InvalidArgumentException('Rejection reason must contain between 1 and 1000 characters.');
        }
    }
}
