<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Account\Account\Domain\Entity\AccountSnapshot;
use Source\Account\Account\Domain\Repository\AccountSnapshotRepositoryInterface;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotIdentifier;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotProfile;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotStatus;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Domain\Entity\PaymentMethod;
use Source\Monetization\Account\Domain\Repository\PaymentMethodRepositoryInterface;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodStatus;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodType;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Application\Exception\ApprovedSnapshotRequiredException;
use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Application\Exception\TopUpIdempotencyConflictException;
use Source\Monetization\Prepaid\Application\Service\PrepaidTopUpGatewayInterface;
use Source\Monetization\Prepaid\Application\Service\TopUpAmountLimits;
use Source\Monetization\Prepaid\Application\Service\TopUpPaymentResult;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUp;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpInput;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpOutput;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\Repository\PrepaidTopUpRepositoryInterface;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;
use Source\Monetization\Principal\Domain\Entity\Principal;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Tests\Helper\PaymentCardFixture;
use Tests\Helper\PrepaidTopUpFixture;
use Tests\Helper\StrTestHelper;
use Throwable;

class StartPrepaidTopUpTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function rejectedRequests(): iterable
    {
        yield 'no account' => ['account', UnauthorizedException::class];
        yield 'no principal' => ['principal', UnauthorizedException::class];
        yield 'other account principal' => ['foreign_principal', UnauthorizedException::class];
        yield 'suspended' => ['suspended', UnauthorizedException::class];
        yield 'unreachable' => ['unreachable', UnauthorizedException::class];
        yield 'deny' => ['deny', UnauthorizedException::class];
        yield 'session reauthentication' => ['step_up', StepUpAuthenticationRequiredException::class];
        yield 'no card' => ['card', InvalidPaymentMethodException::class];
        yield 'foreign card' => ['foreign_card', InvalidPaymentMethodException::class];
        yield 'inactive card' => ['inactive_card', InvalidPaymentMethodException::class];
        yield 'no customer' => ['customer', InvalidPaymentMethodException::class];
        yield 'no saved snapshot' => ['snapshot', ApprovedSnapshotRequiredException::class];
        yield 'foreign snapshot' => ['foreign_snapshot', ApprovedSnapshotRequiredException::class];
        yield 'unapproved snapshot' => ['unapproved_snapshot', ApprovedSnapshotRequiredException::class];
        yield 'key input conflict' => ['conflict', TopUpIdempotencyConflictException::class];
        yield 'key amount conflict' => ['conflict_amount', TopUpIdempotencyConflictException::class];
    }

    /** @param class-string<Throwable> $exception */
    #[DataProvider('rejectedRequests')]
    public function testRejectsBeforePersistingOrCallingStripe(string $scenario, string $exception): void
    {
        $f = new PaymentCardFixture($scenario !== 'customer');
        $principal = new Principal($f->principalId, $f->identityId, $scenario === 'foreign_principal' ? new AccountIdentifier(StrTestHelper::generateUuid()) : $f->account->accountIdentifier(), $scenario === 'suspended' ? PrincipalStatus::SUSPENDED : PrincipalStatus::ACTIVE);
        $f->monetizationAccountRepository->shouldReceive('findByAccountIdentifier')->andReturn($scenario === 'account' ? null : $f->account);
        $f->principalRepository->shouldReceive('findById')->andReturn($scenario === 'principal' ? null : $principal);
        $f->principalReachability->shouldReceive('canAccess')->andReturn($scenario !== 'unreachable');
        $f->policyEvaluator->shouldReceive('evaluate')->andReturn($scenario !== 'deny');
        if ($scenario === 'step_up') {
            $f->stepUpAuthenticationStorageService->shouldReceive('requireValid')->andThrow(new StepUpAuthenticationRequiredException());
        } elseif (! in_array($scenario, ['account', 'principal', 'foreign_principal', 'suspended', 'unreachable', 'deny'], true)) {
            $f->allowStepUp();
        }
        $methods = PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class);
        $cardId = new PaymentMethodIdentifier(StrTestHelper::generateUuid());
        $method = new PaymentMethod($cardId, $scenario === 'foreign_card' ? new MonetizationAccountIdentifier(StrTestHelper::generateUuid()) : $f->accountId, new ExternalPaymentMethodId('pm_test123'), PaymentMethodType::CARD, status: $scenario === 'inactive_card' ? PaymentMethodStatus::INACTIVE : PaymentMethodStatus::ACTIVE);
        $methods->shouldReceive('findById')->andReturn($scenario === 'card' ? null : $method);
        $snapshots = PaymentCardFixture::mock(AccountSnapshotRepositoryInterface::class);
        $snapshot = new AccountSnapshot(new AccountSnapshotIdentifier(StrTestHelper::generateUuid()), $scenario === 'foreign_snapshot' ? new AccountIdentifier(StrTestHelper::generateUuid()) : $f->account->accountIdentifier(), $scenario === 'unapproved_snapshot' ? AccountSnapshotStatus::REJECTED : AccountSnapshotStatus::APPROVED, new AccountSnapshotProfile('a@example.com', 'corporation', 'Saved', 'active', '123', 'JP', null, '123', null, 'address', null), [], new DateTimeImmutable());
        $snapshots->shouldReceive('findCurrent')->andReturn($scenario === 'snapshot' ? null : $snapshot);
        $repository = PaymentCardFixture::mock(PrepaidTopUpRepositoryInterface::class);
        $existing = $scenario === 'conflict_amount' ? new PrepaidTopUp(new PrepaidTopUpIdentifier(StrTestHelper::generateUuid()), $f->account->accountIdentifier(), $f->accountId, $cardId, new Money(2000, Currency::USD), new TopUpIdempotencyKey('checkout-1'), $snapshot->snapshotIdentifier(), new PaymentCustomerId('cus_test123'), $method->externalPaymentMethodId(), new DateTimeImmutable()) : null;
        $repository->shouldReceive('findByKey')->andReturn($scenario === 'conflict' ? PrepaidTopUpFixture::create() : $existing);
        $repository->shouldNotReceive('createOrFind');
        $repository->shouldNotReceive('recordPaymentIntent');
        $gateway = PaymentCardFixture::mock(PrepaidTopUpGatewayInterface::class);
        $gateway->shouldNotReceive('startOrResume');
        $useCase = new StartPrepaidTopUp($f->monetizationAccountRepository, $f->principalRepository, $f->principalReachability, $f->policyEvaluator, $f->stepUpAuthenticationStorageService, $methods, $snapshots, $repository, $gateway, PaymentCardFixture::mock(UuidGeneratorInterface::class), new TopUpAmountLimits(100, 100000));
        $this->expectException($exception);
        $useCase->process(new StartPrepaidTopUpInput($f->account->accountIdentifier(), $f->principalId, $cardId, new Money(1000, Currency::USD), new TopUpIdempotencyKey('checkout-1')), new StartPrepaidTopUpOutput());
    }

    public function testPersistsBeforePaymentAndRecoversLostResponseWithOriginalSnapshot(): void
    {
        $f = new PaymentCardFixture();
        $principal = new Principal($f->principalId, $f->identityId, $f->account->accountIdentifier(), PrincipalStatus::ACTIVE);
        $f->monetizationAccountRepository->shouldReceive('findByAccountIdentifier')->times(2)->andReturn($f->account);
        $f->principalRepository->shouldReceive('findById')->times(2)->andReturn($principal);
        $f->principalReachability->shouldReceive('canAccess')->times(2)->andReturnTrue();
        $f->policyEvaluator->shouldReceive('evaluate')->with($principal, Action::PREPAID_TOP_UP_CREATE, Mockery::on(fn (Resource $r): bool => $r->type() === ResourceType::PREPAID_TOP_UP && (string) $r->accountIdentifier() === (string) $f->account->accountIdentifier()))->times(2)->andReturnTrue();
        $f->allowStepUp();
        $f->allowStepUp();
        $cardId = new PaymentMethodIdentifier(StrTestHelper::generateUuid());
        $method = new PaymentMethod($cardId, $f->accountId, new ExternalPaymentMethodId('pm_test123'), PaymentMethodType::CARD);
        $methods = PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class);
        $methods->shouldReceive('findById')->times(2)->andReturn($method);
        $snapshots = PaymentCardFixture::mock(AccountSnapshotRepositoryInterface::class);
        $snapshotId = new AccountSnapshotIdentifier(StrTestHelper::generateUuid());
        $snapshot = new AccountSnapshot($snapshotId, $f->account->accountIdentifier(), AccountSnapshotStatus::APPROVED, new AccountSnapshotProfile('a@example.com', 'corporation', 'Saved name', 'active', '123', 'JP', null, '123', null, 'address', null), [], new DateTimeImmutable());
        $snapshots->shouldReceive('findCurrent')->once()->andReturn($snapshot);
        $repository = PaymentCardFixture::mock(PrepaidTopUpRepositoryInterface::class);
        $saved = null;
        $repository->shouldReceive('findByKey')->times(2)->andReturnUsing(static function () use (&$saved): ?PrepaidTopUp {
            return $saved;
        });
        $repository->shouldReceive('createOrFind')->once()->andReturnUsing(static function (PrepaidTopUp $topUp) use (&$saved): PrepaidTopUp {
            $saved = $topUp;

            return $topUp;
        });
        $gateway = PaymentCardFixture::mock(PrepaidTopUpGatewayInterface::class);
        $gateway->shouldReceive('startOrResume')->once()->ordered()->andReturnUsing(static function (PrepaidTopUp $topUp) use (&$saved, $snapshotId): never {
            self::assertSame($saved, $topUp);
            self::assertSame($snapshotId, $topUp->snapshotIdentifier());

            throw new PrepaidTopUpGatewayException();
        });
        $result = new TopUpPaymentResult(new StripePaymentIntentId('pi_test123'), TopUpPaymentStatus::REQUIRES_ACTION, 'test_secret');
        $gateway->shouldReceive('startOrResume')->once()->ordered()->andReturnUsing(static function (PrepaidTopUp $topUp) use (&$saved, $result): TopUpPaymentResult {
            self::assertSame($saved, $topUp);

            return $result;
        });
        $repository->shouldReceive('recordPaymentIntent')->once();
        $uuid = PaymentCardFixture::mock(UuidGeneratorInterface::class);
        $uuid->shouldReceive('generate')->once()->andReturn(StrTestHelper::generateUuid());
        $useCase = new StartPrepaidTopUp($f->monetizationAccountRepository, $f->principalRepository, $f->principalReachability, $f->policyEvaluator, $f->stepUpAuthenticationStorageService, $methods, $snapshots, $repository, $gateway, $uuid, new TopUpAmountLimits(100, 100000));
        $input = new StartPrepaidTopUpInput($f->account->accountIdentifier(), $f->principalId, $cardId, new Money(1000, Currency::USD), new TopUpIdempotencyKey('checkout-1'));

        try {
            $useCase->process($input, new StartPrepaidTopUpOutput());
            self::fail('Expected lost response');
        } catch (PrepaidTopUpGatewayException) {
        }
        $output = new StartPrepaidTopUpOutput();
        $useCase = new StartPrepaidTopUp($f->monetizationAccountRepository, $f->principalRepository, $f->principalReachability, $f->policyEvaluator, $f->stepUpAuthenticationStorageService, $methods, $snapshots, $repository, $gateway, $uuid, new TopUpAmountLimits(null, null));
        $useCase->process($input, $output);
        self::assertSame('requires_action', $output->toArray()['status']);
        self::assertSame('test_secret', $output->toArray()['clientSecret']);
        self::assertFalse($output->created());
    }
}
