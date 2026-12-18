<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use InvalidArgumentException;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;

readonly class AdvertisementTerms
{
    public function __construct(
        private Money $cpc,
        private ContractPeriod $period,
        private Money $budget,
        private bool $autoRenew,
    ) {
        if ($cpc->currency() !== Currency::USD || $budget->currency() !== Currency::USD
            || $cpc->amount() < 20 || $budget->amount() < $cpc->amount()) {
            throw new InvalidArgumentException('CPC must be at least 20 USD cents and the USD budget must cover CPC.');
        }
    }

    public function cpc(): Money
    {
        return $this->cpc;
    }

    public function period(): ContractPeriod
    {
        return $this->period;
    }

    public function budget(): Money
    {
        return $this->budget;
    }

    public function autoRenew(): bool
    {
        return $this->autoRenew;
    }
}
