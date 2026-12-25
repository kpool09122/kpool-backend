<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Domain\Entity;

use DateTimeImmutable;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotIdentifier;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Money;

readonly class PrepaidTopUp
{
    public function __construct(
        private PrepaidTopUpIdentifier $topUpIdentifier,
        private AccountIdentifier $accountIdentifier,
        private MonetizationAccountIdentifier $monetizationAccountIdentifier,
        private PaymentMethodIdentifier $paymentMethodIdentifier,
        private Money $money,
        private TopUpIdempotencyKey $idempotencyKey,
        private AccountSnapshotIdentifier $snapshotIdentifier,
        private PaymentCustomerId $paymentCustomerId,
        private ExternalPaymentMethodId $externalPaymentMethodId,
        private DateTimeImmutable $createdAt,
        private ?StripePaymentIntentId $paymentIntentId = null,
    ) {
    }

    public function topUpIdentifier(): PrepaidTopUpIdentifier
    {
        return $this->topUpIdentifier;
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function monetizationAccountIdentifier(): MonetizationAccountIdentifier
    {
        return $this->monetizationAccountIdentifier;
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

    public function snapshotIdentifier(): AccountSnapshotIdentifier
    {
        return $this->snapshotIdentifier;
    }

    public function paymentCustomerId(): PaymentCustomerId
    {
        return $this->paymentCustomerId;
    }

    public function externalPaymentMethodId(): ExternalPaymentMethodId
    {
        return $this->externalPaymentMethodId;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function paymentIntentId(): ?StripePaymentIntentId
    {
        return $this->paymentIntentId;
    }

    public function matches(PaymentMethodIdentifier $paymentMethodIdentifier, Money $money): bool
    {
        return (string) $this->paymentMethodIdentifier === (string) $paymentMethodIdentifier
            && $this->money->amount() === $money->amount()
            && $this->money->currency() === $money->currency();
    }
}
