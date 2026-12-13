<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\OnboardSeller;

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Account\Account\Domain\Entity\Account;
use Source\Account\Account\Domain\Repository\AccountRepositoryInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSeller;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerInput;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerOutput;
use Source\Monetization\Account\Domain\Exception\UnsupportedOnboardingCountryException;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\Capability;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\CountryCode;
use Source\Shared\Domain\ValueObject\Email;
use Tests\Helper\BankAccountLinkFixture;

class OnboardSellerTest extends TestCase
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
        $accountRepository = BankAccountLinkFixture::mock(AccountRepositoryInterface::class);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $useCase = new OnboardSeller($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $accountRepository);
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), new OnboardSellerOutput());
    }

    public function testRejectsExpiredStepUpBeforeExternalSideEffects(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize();
        $fixture->stepUpAuthenticationStorageService->shouldReceive('requireValid')->once()->andThrow(new StepUpAuthenticationRequiredException());
        $accountRepository = BankAccountLinkFixture::mock(AccountRepositoryInterface::class);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $useCase = new OnboardSeller($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $accountRepository);
        $this->expectException(StepUpAuthenticationRequiredException::class);
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), new OnboardSellerOutput());
    }

    public function testReissuesFreshLinksForOnlyTheLinkedAccount(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize(times: 2);
        $fixture->allowStepUp();
        $fixture->allowStepUp();
        $connectedId = new ConnectedAccountId('acct_test123456');
        $fixture->account->linkStripeConnectedAccount($connectedId);
        $accountRepository = BankAccountLinkFixture::mock(AccountRepositoryInterface::class);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('createAccountLink')->with($connectedId)->twice()->andReturn('https://connect.stripe.com/first', 'https://connect.stripe.com/second');
        $useCase = new OnboardSeller($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $accountRepository);
        $output = new OnboardSellerOutput();
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), $output);
        self::assertSame(['onboardingUrl' => 'https://connect.stripe.com/first'], $output->toArray());
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), $output);
        self::assertSame(['onboardingUrl' => 'https://connect.stripe.com/second'], $output->toArray());
    }

    public function testCreatesAndPersistsConnectedAccountBeforeLinkIssuance(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize();
        $fixture->allowStepUp();
        $accountRepository = BankAccountLinkFixture::mock(AccountRepositoryInterface::class);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('supportedOnboardingCountries')->once()->andReturn([CountryCode::JAPAN]);
        $sellerAccount = BankAccountLinkFixture::mock(Account::class);
        $sellerAccount->shouldReceive('email')->once()->andReturn(new Email('registered-seller@example.com'));
        $accountRepository->shouldReceive('findById')->with($fixture->account->accountIdentifier())->once()->andReturn($sellerAccount);
        $connectedId = new ConnectedAccountId('acct_new123456');
        $gateway->shouldReceive('createConnectedAccount')->once()->withArgs(static fn (Email $email, CountryCode $country): bool => (string) $email === 'registered-seller@example.com' && $country === CountryCode::JAPAN)->andReturn($connectedId);
        $fixture->monetizationAccountRepository->shouldReceive('save')->with($fixture->account)->once()->globally()->ordered();
        $gateway->shouldReceive('createAccountLink')->with($connectedId)->once()->globally()->ordered()->andReturn('https://connect.stripe.com/new');
        $useCase = new OnboardSeller($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $accountRepository);
        $output = new OnboardSellerOutput();
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), $output);
        self::assertSame($connectedId, $fixture->account->stripeConnectedAccountId());
        self::assertTrue($fixture->account->canSell());
        self::assertFalse($fixture->account->hasCapability(Capability::RECEIVE_PAYOUT));
        self::assertSame(['onboardingUrl' => 'https://connect.stripe.com/new'], $output->toArray());
    }

    public function testRejectsUnsupportedCountryBeforeCreatingAnAccount(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize();
        $fixture->allowStepUp();
        $accountRepository = BankAccountLinkFixture::mock(AccountRepositoryInterface::class);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('supportedOnboardingCountries')->once()->andReturn([CountryCode::JAPAN]);
        $gateway->shouldNotReceive('createConnectedAccount');
        $useCase = new OnboardSeller($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $accountRepository);

        $this->expectException(UnsupportedOnboardingCountryException::class);
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::CANADA), new OnboardSellerOutput());
    }

    public function testReissuanceDoesNotReuseEarlierPermission(): void
    {
        $fixture = new BankAccountLinkFixture();
        $fixture->authorize(times: 2, nextAllowed: false);
        $fixture->allowStepUp();
        $connectedId = new ConnectedAccountId('acct_test123456');
        $fixture->account->linkStripeConnectedAccount($connectedId);
        $accountRepository = BankAccountLinkFixture::mock(AccountRepositoryInterface::class);
        $gateway = BankAccountLinkFixture::mock(ConnectGatewayInterface::class);
        $gateway->shouldReceive('createAccountLink')->with($connectedId)->once()->andReturn('https://connect.stripe.com/first');
        $useCase = new OnboardSeller($fixture->monetizationAccountRepository, $gateway, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $accountRepository);
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), new OnboardSellerOutput());
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new OnboardSellerInput($fixture->account->accountIdentifier(), $fixture->principalId, CountryCode::JAPAN), new OnboardSellerOutput());
    }
}
