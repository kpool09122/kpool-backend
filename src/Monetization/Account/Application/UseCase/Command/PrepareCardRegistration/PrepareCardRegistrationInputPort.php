<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\PrepareCardRegistration;

use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface PrepareCardRegistrationInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function externalPaymentMethodId(): ExternalPaymentMethodId;

    public function operatorPrincipalIdentifier(): PrincipalIdentifier;
}
