<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Money;

interface StartPrepaidTopUpInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function operatorPrincipalIdentifier(): PrincipalIdentifier;

    public function paymentMethodIdentifier(): PaymentMethodIdentifier;

    public function money(): Money;

    public function idempotencyKey(): TopUpIdempotencyKey;
}
