<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Domain\ValueObject;

use InvalidArgumentException;
use Source\Shared\Domain\ValueObject\Foundation\StringBaseValue;

class TopUpIdempotencyKey extends StringBaseValue
{
    protected function validate(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid top-up idempotency key.');
        }
    }
}
