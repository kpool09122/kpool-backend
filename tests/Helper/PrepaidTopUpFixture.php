<?php

declare(strict_types=1);

namespace Tests\Helper;

use DateTimeImmutable;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotIdentifier;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;

class PrepaidTopUpFixture
{
    public static function create(?StripePaymentIntentId $intent = null, ?DateTimeImmutable $createdAt = null): PrepaidTopUp
    {
        return new PrepaidTopUp(
            new PrepaidTopUpIdentifier(StrTestHelper::generateUuid()),
            new AccountIdentifier(StrTestHelper::generateUuid()),
            new MonetizationAccountIdentifier(StrTestHelper::generateUuid()),
            new PaymentMethodIdentifier(StrTestHelper::generateUuid()),
            new Money(1000, Currency::USD),
            new TopUpIdempotencyKey('checkout-test'),
            new AccountSnapshotIdentifier(StrTestHelper::generateUuid()),
            new PaymentCustomerId('cus_test123'),
            new ExternalPaymentMethodId('pm_test123'),
            $createdAt ?? new DateTimeImmutable(),
            $intent,
        );
    }
}
