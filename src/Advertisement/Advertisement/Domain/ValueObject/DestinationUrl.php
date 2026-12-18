<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use InvalidArgumentException;
use Source\Shared\Domain\ValueObject\Foundation\StringBaseValue;

class DestinationUrl extends StringBaseValue
{
    public function __construct(string $value)
    {
        parent::__construct($value);
        $this->validate($value);
    }

    protected function validate(string $value): void
    {
        if (filter_var($value, FILTER_VALIDATE_URL) === false
            || ! in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)
            || parse_url($value, PHP_URL_USER) !== null
            || parse_url($value, PHP_URL_PASS) !== null) {
            throw new InvalidArgumentException('Destination must be an HTTP(S) URL without credentials.');
        }
    }
}
