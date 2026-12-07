<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount;

use Application\Models\Monetization\MonetizationPayoutAccount;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount\DeletePayoutAccount;
use Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount\DeletePayoutAccountInput;
use Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount\SyncPayoutAccount;
use Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount\SyncPayoutAccountInput;
use Source\Monetization\Account\Domain\Entity\MonetizationAccount;
use Source\Monetization\Account\Domain\Entity\PayoutAccount;
use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;
use Source\Monetization\Account\Domain\Factory\PayoutAccountFactoryInterface;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PayoutAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalPayoutAccount;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PayoutAccountMeta;
use Source\Monetization\Account\Domain\ValueObject\PayoutAccountStatus;
use Source\Monetization\Account\Infrastructure\Repository\MonetizationAccountRepository;
use Source\Monetization\Account\Infrastructure\Repository\PayoutAccountRepository;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\CreateMonetizationAccount;
use Tests\Helper\CreatePayoutAccount;
use Tests\Helper\PaymentCardFixture;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class SyncPayoutAccountTest extends TestCase
{
    #[Group('useDb')]
    public function testCreationUpdateAndDeletionWriteOnlyTheBanksRelevantToEachEvent(): void
    {
        $accountId = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        CreateMonetizationAccount::create((string) $accountId, ['stripe_connected_account_id' => 'acct_test123']);
        $foreign = StrTestHelper::generateUuid();
        CreatePayoutAccount::create($foreign);
        $localOnly = StrTestHelper::generateUuid();
        CreatePayoutAccount::create($localOnly, ['monetization_account_id' => (string) $accountId]);
        $usd = new ExternalPayoutAccount(new ExternalAccountId('ba_usd12345'), new PayoutAccountMeta('US Bank', '6789', 'US', 'usd'), true);
        $eur = new ExternalPayoutAccount(new ExternalAccountId('ba_eur12345'), new PayoutAccountMeta('EU Bank', '1111', 'DE', 'eur'), false);
        $changed = new ExternalPayoutAccount($usd->externalAccountId, new PayoutAccountMeta('New Bank Name', '6789', 'US', 'usd'), false);
        $newDefault = new ExternalPayoutAccount($eur->externalAccountId, $eur->meta, true);
        $stripeOnly = new ExternalPayoutAccount(new ExternalAccountId('ba_jpy12345'), new PayoutAccountMeta('JP Bank', '2222', 'JP', 'jpy'), false);
        $gateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('getPayoutAccounts')->with(Mockery::on(static fn (ConnectedAccountId $id): bool => (string) $id === 'acct_test123'))->times(7)
            ->andReturn([$usd, $eur], [$changed, $eur], [$newDefault, $stripeOnly], [$newDefault, $stripeOnly], [$newDefault], [], []);
        $repository = new PayoutAccountRepository();
        $accounts = new MonetizationAccountRepository();
        $factory = $this->app()->make(PayoutAccountFactoryInterface::class);
        $useCase = new SyncPayoutAccount($accounts, $repository, $factory, $gateway);
        $deletePayoutAccount = new DeletePayoutAccount($accounts, $repository, $gateway);
        $input = new SyncPayoutAccountInput(new ConnectedAccountId('acct_test123'));
        DB::transaction(static fn () => $useCase->process($input));
        $first = $repository->findByExternalAccountId($usd->externalAccountId);
        self::assertNotNull($first);
        $id = (string) $first->payoutAccountIdentifier();
        self::assertSame('usd', $first->meta()?->currency());
        self::assertTrue($first->isDefault());
        DB::transaction(static fn () => $useCase->process($input));
        $updated = $repository->findByExternalAccountId($usd->externalAccountId);
        self::assertNotNull($updated);
        self::assertSame($id, (string) $updated->payoutAccountIdentifier());
        self::assertSame('New Bank Name', $updated->meta()?->bankName());
        self::assertFalse($updated->isDefault());
        $deleteUsd = new DeletePayoutAccountInput($input->connectedAccountId(), $usd->externalAccountId);
        DB::transaction(static fn () => $deletePayoutAccount->process($deleteUsd));
        $deleted = $repository->findByExternalAccountId($usd->externalAccountId);
        $remaining = $repository->findByExternalAccountId($eur->externalAccountId);
        self::assertNotNull($deleted);
        self::assertNotNull($remaining);
        self::assertSame(PayoutAccountStatus::INACTIVE, $deleted->status());
        self::assertSame(PayoutAccountStatus::ACTIVE, $remaining->status());
        self::assertTrue($remaining->isDefault());
        self::assertNull($repository->findByExternalAccountId($stripeOnly->externalAccountId));

        DB::transaction(static fn () => $deletePayoutAccount->process($deleteUsd));
        DB::transaction(static fn () => $useCase->process($input));
        $deleted = $repository->findByExternalAccountId($usd->externalAccountId);
        $remaining = $repository->findByExternalAccountId($eur->externalAccountId);
        self::assertNotNull($deleted);
        self::assertNotNull($remaining);
        self::assertSame(PayoutAccountStatus::INACTIVE, $deleted->status());
        self::assertSame(PayoutAccountStatus::ACTIVE, $remaining->status());

        $deleteEur = new DeletePayoutAccountInput($input->connectedAccountId(), $eur->externalAccountId);
        DB::transaction(static fn () => $deletePayoutAccount->process($deleteEur));
        DB::transaction(static fn () => $deletePayoutAccount->process($deleteEur));
        self::assertSame(1, MonetizationPayoutAccount::query()->where('monetization_account_id', (string) $accountId)->where('status', 'active')->count());
        self::assertSame(3, MonetizationPayoutAccount::query()->where('monetization_account_id', (string) $accountId)->count());
        self::assertSame('active', MonetizationPayoutAccount::query()->findOrFail($localOnly)->status);
        self::assertSame('active', MonetizationPayoutAccount::query()->findOrFail($foreign)->status);
    }

    public function testUnknownConnectedAccountIsAcknowledgedWithoutCallingProviderOrWriting(): void
    {
        $accounts = PaymentCardFixture::mock(MonetizationAccountRepositoryInterface::class);
        $accounts->shouldReceive('findByConnectedAccountId')->once()->andReturnNull();
        $useCase = new SyncPayoutAccount(
            $accounts,
            PaymentCardFixture::mock(PayoutAccountRepositoryInterface::class),
            PaymentCardFixture::mock(PayoutAccountFactoryInterface::class),
            PaymentCardFixture::mock(ConnectGatewayInterface::class),
        );
        $useCase->process(new SyncPayoutAccountInput(new ConnectedAccountId('acct_unknown123')));
    }

    #[Group('useDb')]
    public function testFailureAfterAnActualWriteRollsBackAndAllowsRetry(): void
    {
        $accountId = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        CreateMonetizationAccount::create((string) $accountId, ['stripe_connected_account_id' => 'acct_test123']);
        $gateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $banks = [new ExternalPayoutAccount(new ExternalAccountId('ba_first123'), new PayoutAccountMeta('First', '1111', 'US', 'usd'), true), new ExternalPayoutAccount(new ExternalAccountId('ba_second123'), new PayoutAccountMeta('Second', '2222', 'JP', 'jpy'), true)];
        $gateway->shouldReceive('getPayoutAccounts')->twice()->andReturn($banks);
        $concrete = new PayoutAccountRepository();
        $repository = PaymentCardFixture::mock(PayoutAccountRepositoryInterface::class);
        $repository->shouldReceive('findByMonetizationAccountId')->once()->andReturn([]);
        $repository->shouldReceive('save')->once()->ordered()->andReturnUsing(static function (PayoutAccount $account) use ($concrete): void {
            $concrete->save($account);
            self::assertSame(1, MonetizationPayoutAccount::query()->count());
        });
        $repository->shouldReceive('save')->once()->ordered()->andThrow(new RuntimeException('late write failure'));
        $input = new SyncPayoutAccountInput(new ConnectedAccountId('acct_test123'));
        $factory = $this->app()->make(PayoutAccountFactoryInterface::class);
        $useCase = new SyncPayoutAccount(new MonetizationAccountRepository(), $repository, $factory, $gateway);

        try {
            DB::transaction(static fn () => $useCase->process($input));
            self::fail('Expected late persistence failure');
        } catch (RuntimeException $e) {
            self::assertSame('late write failure', $e->getMessage());
        }
        self::assertSame(0, MonetizationPayoutAccount::query()->count());
        $retry = new SyncPayoutAccount(new MonetizationAccountRepository(), $concrete, $factory, $gateway);
        DB::transaction(static fn () => $retry->process($input));
        self::assertSame(2, MonetizationPayoutAccount::query()->where('status', 'active')->count());
    }

    #[Group('useDb')]
    public function testProviderFailurePreservesExistingMaskedData(): void
    {
        $id = StrTestHelper::generateUuid();
        CreateMonetizationAccount::create($id, ['stripe_connected_account_id' => 'acct_test123']);
        $bankId = StrTestHelper::generateUuid();
        CreatePayoutAccount::create($bankId, ['monetization_account_id' => $id, 'bank_name' => 'Original', 'currency' => 'usd', 'last4' => '6789', 'is_default' => true]);
        $before = MonetizationPayoutAccount::query()->findOrFail($bankId)->toArray();
        $gateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('getPayoutAccounts')->once()->andThrow(new PayoutAccountSynchronizationException());
        $useCase = new SyncPayoutAccount(
            new MonetizationAccountRepository(),
            new PayoutAccountRepository(),
            $this->app()->make(PayoutAccountFactoryInterface::class),
            $gateway,
        );

        try {
            DB::transaction(static fn () => $useCase->process(new SyncPayoutAccountInput(new ConnectedAccountId('acct_test123'))));
            self::fail('Expected provider failure');
        } catch (PayoutAccountSynchronizationException) {
            self::assertSame($before, MonetizationPayoutAccount::query()->findOrFail($bankId)->toArray());
        }
    }

    public function testLateUpdateCannotResurrectAnAccountAbsentFromTheCurrentProviderList(): void
    {
        $accountId = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        $connectedId = new ConnectedAccountId('acct_test123');
        $account = new MonetizationAccount($accountId, new AccountIdentifier(StrTestHelper::generateUuid()), [], null, $connectedId);
        $accounts = PaymentCardFixture::mock(MonetizationAccountRepositoryInterface::class);
        $accounts->shouldReceive('findByConnectedAccountId')->once()->with($connectedId)->andReturn($account);
        $payouts = PaymentCardFixture::mock(PayoutAccountRepositoryInterface::class);
        $payouts->shouldNotReceive('save');
        $gateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('getPayoutAccounts')->once()->with($connectedId)->andReturn([]);
        $factory = PaymentCardFixture::mock(PayoutAccountFactoryInterface::class);
        $useCase = new SyncPayoutAccount($accounts, $payouts, $factory, $gateway);
        $useCase->process(new SyncPayoutAccountInput($connectedId));
    }

    public function testDeletionDoesNotWriteWhileTheReferencedBankIsStillListed(): void
    {
        $accountId = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());
        $connectedId = new ConnectedAccountId('acct_test123');
        $externalId = new ExternalAccountId('ba_test123');
        $account = new MonetizationAccount($accountId, new AccountIdentifier(StrTestHelper::generateUuid()), [], null, $connectedId);

        $accounts = PaymentCardFixture::mock(MonetizationAccountRepositoryInterface::class);
        $accounts->shouldReceive('findByConnectedAccountId')->once()->with($connectedId)->andReturn($account);
        $gateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('getPayoutAccounts')->once()->with($connectedId)
            ->andReturn([new ExternalPayoutAccount($externalId, new PayoutAccountMeta(), false)]);
        $payouts = PaymentCardFixture::mock(PayoutAccountRepositoryInterface::class);
        $payouts->shouldNotReceive('save');
        $deletePayoutAccount = new DeletePayoutAccount($accounts, $payouts, $gateway);
        $deletePayoutAccount->process(new DeletePayoutAccountInput($connectedId, $externalId));
    }
}
