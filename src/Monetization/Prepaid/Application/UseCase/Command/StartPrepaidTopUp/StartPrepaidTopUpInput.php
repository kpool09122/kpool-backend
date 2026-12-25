<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Money;

readonly class StartPrepaidTopUpInput implements StartPrepaidTopUpInputPort
{
    public function __construct(
        private AccountIdentifier $accountIdentifier,
        private PrincipalIdentifier $operatorPrincipalIdentifier,
        private PaymentMethodIdentifier $paymentMethodIdentifier,
        private Money $money,
        private TopUpIdempotencyKey $idempotencyKey,
    ) {
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function operatorPrincipalIdentifier(): PrincipalIdentifier
    {
        return $this->operatorPrincipalIdentifier;
    }

    public function paymentMethodIdentifier(): PaymentMethodIdentifier
    {
        return $this->paymentMethodIdentifier;
    }

    public function money(): Money
    {
        return $this->money;
    }

    public function idempotencyKey(): TopUpIdempotencyKey
    {
        return $this->idempotencyKey;
    }
}
