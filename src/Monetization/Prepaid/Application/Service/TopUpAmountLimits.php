<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Service;

use Source\Monetization\Prepaid\Application\Exception\TopUpAmountOutOfRangeException;
use Source\Monetization\Prepaid\Application\Exception\TopUpConfigurationException;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;

readonly class TopUpAmountLimits
{
    public function __construct(private ?int $minimum, private ?int $maximum)
    {
    }

    /**
     * @throws TopUpConfigurationException
     * @throws TopUpAmountOutOfRangeException
     */
    public function validate(Money $money): void
    {
        if ($this->minimum === null || $this->maximum === null || $this->minimum < 1
            || $this->maximum < $this->minimum || $this->maximum > 99999999) {
            throw new TopUpConfigurationException();
        }
        if ($money->currency() !== Currency::USD || $money->amount() < $this->minimum || $money->amount() > $this->maximum) {
            throw new TopUpAmountOutOfRangeException();
        }
    }
}
