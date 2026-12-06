<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLink;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkInput;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkOutput;
use Source\Monetization\Account\Domain\Exception\ConnectedAccountNotLinkedException;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Tests\Helper\BankAccountLinkFixture;

class CreateBankAccountManagementLinkTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /** @return iterable<string, array{string}> */
    public static function unauthorizedCases(): iterable
    {
        foreach (['missing account', 'missing principal', 'foreign principal', 'suspended', 'forced stop', 'unreachable', 'denied'] as $scenario) {
            yield $scenario => [$scenario];
        }
    }

    #[DataProvider('unauthorizedCases')]
    public function testRejectsUnauthorizedBeforeExternalSideEffects(string $scenario): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize($scenario);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $useCase = new CreateBankAccountManagementLink($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService);
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), new CreateBankAccountManagementLinkOutput());
    }

    public function testRejectsExpiredStepUpBeforeExternalSideEffects(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize();
        $fixture->stepUpAuthenticationStorageService->shouldReceive('requireValid')->once()->andThrow(new StepUpAuthenticationRequiredException());
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $useCase = new CreateBankAccountManagementLink($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService);
        $this->expectException(StepUpAuthenticationRequiredException::class);
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), new CreateBankAccountManagementLinkOutput());
    }

    public function testReissuesFreshLinksForOnlyTheLinkedAccount(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize(times: 2);
        $fixture->allowStepUp();
        $fixture->allowStepUp();
        $connectedId = new ConnectedAccountId('acct_test123456');
        $fixture->account->linkStripeConnectedAccount($connectedId);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('createLoginLink')->with($connectedId)->twice()->andReturn('https://connect.stripe.com/first', 'https://connect.stripe.com/second');
        $useCase = new CreateBankAccountManagementLink($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService);
        $output = new CreateBankAccountManagementLinkOutput();
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), $output);
        self::assertSame(['managementUrl' => 'https://connect.stripe.com/first'], $output->toArray());
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), $output);
        self::assertSame(['managementUrl' => 'https://connect.stripe.com/second'], $output->toArray());
    }

    public function testRejectsUnlinkedAccountWithoutCreatingOne(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize();
        $fixture->allowStepUp();
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $useCase = new CreateBankAccountManagementLink($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService);
        $this->expectException(ConnectedAccountNotLinkedException::class);
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), new CreateBankAccountManagementLinkOutput());
    }

    public function testReissuanceDoesNotReuseEarlierPermission(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize(times: 2, nextAllowed: false);
        $fixture->allowStepUp();
        $connectedId = new ConnectedAccountId('acct_test123456');
        $fixture->account->linkStripeConnectedAccount($connectedId);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('createLoginLink')->with($connectedId)->once()->andReturn('https://connect.stripe.com/first');
        $useCase = new CreateBankAccountManagementLink($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService);
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), new CreateBankAccountManagementLinkOutput());
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new CreateBankAccountManagementLinkInput($fixture->account->accountIdentifier(), $fixture->principalId), new CreateBankAccountManagementLinkOutput());
    }
}
