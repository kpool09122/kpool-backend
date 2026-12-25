<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Infrastructure\Repository;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Source\Account\Account\Domain\Repository\AccountSnapshotRepositoryInterface;
use Source\Account\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\Repository\PrepaidTopUpRepositoryInterface;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Tests\Helper\CreateAccountSnapshot;
use Tests\Helper\CreateMonetizationAccount;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class PrepaidTopUpRepositoryTest extends TestCase
{
    public function testAtomicallyRetainsOriginalRequestForSameAccountAndKey(): void
    {
        Storage::fake('verification-documents');
        $policy = $this->createStub(PolicyEvaluatorInterface::class);
        $policy->method('evaluate')->willReturn(true);
        $this->app()->instance(PolicyEvaluatorInterface::class, $policy);
        $account = CreateAccountSnapshot::account();
        $snapshot = CreateAccountSnapshot::save($account);
        $monetization = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        CreateMonetizationAccount::create((string) $monetization, ['account_id' => (string) $account]);
        $topUp = new PrepaidTopUp(new PrepaidTopUpIdentifier(StrTestHelper::generateUuid()), $account, $monetization, new PaymentMethodIdentifier(StrTestHelper::generateUuid()), new Money(1000, Currency::USD), new TopUpIdempotencyKey('same-key'), $snapshot->snapshotIdentifier(), new PaymentCustomerId('cus_test123'), new ExternalPaymentMethodId('pm_test123'), new DateTimeImmutable('2026-12-25 00:00:00'));
        $repository = $this->app()->make(PrepaidTopUpRepositoryInterface::class);
        self::assertNull($repository->findByKey($account, $topUp->idempotencyKey()));
        $stored = $repository->createOrFind($topUp);
        self::assertEquals($topUp, $stored);
        $different = new PrepaidTopUp(new PrepaidTopUpIdentifier(StrTestHelper::generateUuid()), $account, $monetization, $topUp->paymentMethodIdentifier(), new Money(2000, Currency::USD), $topUp->idempotencyKey(), $snapshot->snapshotIdentifier(), $topUp->paymentCustomerId(), $topUp->externalPaymentMethodId(), new DateTimeImmutable());
        self::assertEquals($topUp, $repository->createOrFind($different));
        self::assertSame(1, DB::table('monetization_prepaid_top_ups')->count());
        $intent = new StripePaymentIntentId('pi_test123');
        $repository->recordPaymentIntent($topUp->topUpIdentifier(), $intent);
        $repository->recordPaymentIntent($topUp->topUpIdentifier(), $intent);
        $loaded = $repository->findByKey($account, $topUp->idempotencyKey());
        self::assertNotNull($loaded);
        self::assertSame('pi_test123', (string) $loaded->paymentIntentId());

        try {
            $repository->recordPaymentIntent($topUp->topUpIdentifier(), new StripePaymentIntentId('pi_other123'));
            self::fail('An existing PaymentIntent association must not be replaced.');
        } catch (LogicException $e) {
            self::assertSame('Top-up payment intent association cannot be replaced.', $e->getMessage());
        }
        self::assertSame('pi_test123', (string) $repository->findByKey($account, $topUp->idempotencyKey())?->paymentIntentId());
        self::assertSame((string) $snapshot->snapshotIdentifier(), (string) $loaded->snapshotIdentifier());
        $other = CreateAccountSnapshot::account();
        self::assertNull($repository->findByKey($other, $topUp->idempotencyKey()));
        $otherSnapshot = CreateAccountSnapshot::save($other);
        $otherMonetization = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        CreateMonetizationAccount::create((string) $otherMonetization, ['account_id' => (string) $other]);
        $otherTopUp = new PrepaidTopUp(new PrepaidTopUpIdentifier(StrTestHelper::generateUuid()), $other, $otherMonetization, new PaymentMethodIdentifier(StrTestHelper::generateUuid()), $topUp->money(), $topUp->idempotencyKey(), $otherSnapshot->snapshotIdentifier(), new PaymentCustomerId('cus_other123'), new ExternalPaymentMethodId('pm_other123'), new DateTimeImmutable());
        self::assertEquals($otherTopUp->topUpIdentifier(), $repository->createOrFind($otherTopUp)->topUpIdentifier());
        self::assertSame(2, DB::table('monetization_prepaid_top_ups')->count());
        self::assertNotNull($this->app()->make(AccountSnapshotRepositoryInterface::class)->findById($loaded->snapshotIdentifier()));
    }
}
