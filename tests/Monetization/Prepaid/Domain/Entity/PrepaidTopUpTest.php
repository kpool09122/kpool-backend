<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Domain\Entity;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotIdentifier;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Tests\Helper\StrTestHelper;

class PrepaidTopUpTest extends TestCase
{
    public function testPinsOriginalInputsAndPaymentReferences(): void
    {
        $id = new PrepaidTopUpIdentifier(StrTestHelper::generateUuid());
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $monetization = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        $card = new PaymentMethodIdentifier(StrTestHelper::generateUuid());
        $money = new Money(1000, Currency::USD);
        $key = new TopUpIdempotencyKey('checkout-1');
        $snapshot = new AccountSnapshotIdentifier(StrTestHelper::generateUuid());
        $customer = new PaymentCustomerId('cus_test123');
        $method = new ExternalPaymentMethodId('pm_test123');
        $now = new DateTimeImmutable();
        $topUp = new PrepaidTopUp($id, $account, $monetization, $card, $money, $key, $snapshot, $customer, $method, $now);
        self::assertSame($id, $topUp->topUpIdentifier());
        self::assertSame($account, $topUp->accountIdentifier());
        self::assertSame($monetization, $topUp->monetizationAccountIdentifier());
        self::assertSame($card, $topUp->paymentMethodIdentifier());
        self::assertSame($money, $topUp->money());
        self::assertSame($key, $topUp->idempotencyKey());
        self::assertSame($snapshot, $topUp->snapshotIdentifier());
        self::assertSame($customer, $topUp->paymentCustomerId());
        self::assertSame($method, $topUp->externalPaymentMethodId());
        self::assertSame($now, $topUp->createdAt());
        self::assertNull($topUp->paymentIntentId());
        self::assertTrue($topUp->matches($card, $money));
        self::assertFalse($topUp->matches($card, new Money(1001, Currency::USD)));
        self::assertFalse($topUp->matches(new PaymentMethodIdentifier(StrTestHelper::generateUuid()), $money));
    }
}
