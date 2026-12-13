<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Domain\Exception;

use DomainException;
use Throwable;

class UnsupportedOnboardingCountryException extends DomainException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('The selected country is unavailable for Stripe onboarding.', 0, $previous);
    }
}
