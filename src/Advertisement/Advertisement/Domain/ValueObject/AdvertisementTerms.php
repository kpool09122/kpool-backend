<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementInputViolation;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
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
        if ($cpc->currency() !== Currency::USD || $budget->currency() !== Currency::USD) {
            throw new InvalidAdvertisementInputException(AdvertisementInputViolation::INVALID_CURRENCY);
        }
        if ($cpc->amount() < 20) {
            throw new InvalidAdvertisementInputException(AdvertisementInputViolation::CPC_BELOW_MINIMUM);
        }
        if ($budget->amount() < $cpc->amount()) {
            throw new InvalidAdvertisementInputException(AdvertisementInputViolation::BUDGET_BELOW_CPC);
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
