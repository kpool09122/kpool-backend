<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability;

use PHPUnit\Framework\Attributes\DataProvider;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapability;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInput;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInterface;
use Source\Monetization\Account\Domain\Entity\MonetizationAccount;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\Capability;
use Source\Monetization\Account\Domain\ValueObject\ConnectAccountStatus;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class SyncReceivePayoutCapabilityTest extends TestCase
{
    public function testResolvesUseCaseThroughContainer(): void
    {
        self::assertInstanceOf(SyncReceivePayoutCapability::class, $this->app()->make(SyncReceivePayoutCapabilityInterface::class));
    }

    /** @return iterable<string, array{bool, ConnectAccountStatus, bool}> */
    public static function readiness(): iterable
    {
        yield 'pending onboarding' => [false, ConnectAccountStatus::PENDING, false];
        yield 'onboarding complete' => [false, ConnectAccountStatus::ENABLED, true];
        yield 'repeated event' => [true, ConnectAccountStatus::ENABLED, true];
        yield 'payouts restricted' => [true, ConnectAccountStatus::RESTRICTED, false];
    }

    #[DataProvider('readiness')]
    public function testSynchronizesOnlyReceivePayoutCapability(bool $hasPayout, ConnectAccountStatus $status, bool $expected): void
    {
        $connectedAccountId = new ConnectedAccountId('acct_test123456');
        $capabilities = [Capability::PURCHASE, Capability::SELL];
        if ($hasPayout) {
            $capabilities[] = Capability::RECEIVE_PAYOUT;
        }
        $account = new MonetizationAccount(
            new MonetizationAccountIdentifier(StrTestHelper::generateUuid()),
            new AccountIdentifier(StrTestHelper::generateUuid()),
            $capabilities,
            null,
            $connectedAccountId,
        );
        $repository = $this->createMock(MonetizationAccountRepositoryInterface::class);
        $repository->expects($this->once())->method('findByConnectedAccountIdForUpdate')
            ->with($connectedAccountId)->willReturn($account);
        $repository->expects($hasPayout === $expected ? $this->never() : $this->once())
            ->method('save');
        $gateway = $this->createMock(ConnectGatewayInterface::class);
        $gateway->expects($this->once())->method('getAccountStatus')
            ->with($connectedAccountId)->willReturn($status);

        (new SyncReceivePayoutCapability($repository, $gateway))->process(new SyncReceivePayoutCapabilityInput($connectedAccountId));

        $this->assertSame($expected, $account->canReceivePayout());
        $this->assertTrue($account->canPurchase());
        $this->assertTrue($account->canSell());
    }

    public function testIgnoresAnUnknownConnectedAccount(): void
    {
        $connectedAccountId = new ConnectedAccountId('acct_test123456');
        $repository = $this->createMock(MonetizationAccountRepositoryInterface::class);
        $repository->expects($this->once())->method('findByConnectedAccountIdForUpdate')
            ->with($connectedAccountId)->willReturn(null);
        $repository->expects($this->never())->method('save');
        $gateway = $this->createMock(ConnectGatewayInterface::class);
        $gateway->expects($this->never())->method('getAccountStatus');

        (new SyncReceivePayoutCapability($repository, $gateway))->process(new SyncReceivePayoutCapabilityInput($connectedAccountId));
    }
}
