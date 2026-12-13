<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Infrastructure\Query;

use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Identity\Domain\ValueObject\StepUpAuthenticationScope;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsInput;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsOutput;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Infrastructure\Query\GetBankAccounts;
use Source\Monetization\Principal\Domain\Entity\Principal;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\CountryCode;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateMonetizationAccount;
use Tests\Helper\CreatePayoutAccount;
use Tests\Helper\PaymentCardFixture;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class GetBankAccountsTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function unauthorizedScenarios(): array
    {
        return array_combine(['missing', 'foreign', 'suspended', 'forced-stop', 'unreachable', 'denied'], array_map(static fn (string $scenario): array => [$scenario], ['missing', 'foreign', 'suspended', 'forced-stop', 'unreachable', 'denied']));
    }

    #[DataProvider('unauthorizedScenarios')]
    public function testRejectsUnauthorizedDirectQueryBeforeAnyBankDataRead(string $scenario): void
    {
        $fixture = new PaymentCardFixture();
        $principal = $scenario === 'missing' ? null : new Principal($fixture->principalId, $fixture->identityId, $scenario === 'foreign' ? new AccountIdentifier(StrTestHelper::generateUuid()) : $fixture->account->accountIdentifier(), match ($scenario) {
            'suspended' => PrincipalStatus::SUSPENDED,
            'forced-stop' => PrincipalStatus::FORCED_STOP,
            default => PrincipalStatus::ACTIVE,
        });
        $fixture->principalRepository->shouldReceive('findById')->once()->with($fixture->principalId)->andReturn($principal);
        if ($scenario === 'unreachable' || $scenario === 'denied') {
            $fixture->principalReachability->shouldReceive('canAccess')->once()->andReturn($scenario !== 'unreachable');
        }
        if ($scenario === 'denied') {
            $fixture->policyEvaluator->shouldReceive('evaluate')->once()->andReturnFalse();
        }
        $connectGateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $query = new GetBankAccounts($fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $connectGateway);
        $this->expectException(UnauthorizedException::class);
        $query->process(new GetBankAccountsInput($fixture->account->accountIdentifier(), $fixture->principalId), new GetBankAccountsOutput());
    }

    public function testRecentAuthenticationIsRequiredAfterPolicyCheck(): void
    {
        $fixture = new PaymentCardFixture();
        $principal = new Principal($fixture->principalId, $fixture->identityId, $fixture->account->accountIdentifier(), PrincipalStatus::ACTIVE);
        $fixture->principalRepository->shouldReceive('findById')->once()->andReturn($principal);
        $fixture->principalReachability->shouldReceive('canAccess')->once()->andReturnTrue();
        $fixture->policyEvaluator->shouldReceive('evaluate')->once()->andReturnTrue();
        $fixture->stepUpAuthenticationStorageService->shouldReceive('requireValid')->once()->with($fixture->identityId, StepUpAuthenticationScope::RECENT_AUTHENTICATION)->andThrow(new StepUpAuthenticationRequiredException());
        $connectGateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $query = new GetBankAccounts($fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $connectGateway);
        $this->expectException(StepUpAuthenticationRequiredException::class);
        $query->process(new GetBankAccountsInput($fixture->account->accountIdentifier(), $fixture->principalId), new GetBankAccountsOutput());
    }

    #[Group('useDb')]
    public function testUnregisteredAccountAndRepeatInvocationRechecksPolicy(): void
    {
        $fixture = new PaymentCardFixture();
        $principal = new Principal($fixture->principalId, $fixture->identityId, $fixture->account->accountIdentifier(), PrincipalStatus::ACTIVE);
        $fixture->principalRepository->shouldReceive('findById')->twice()->andReturn($principal);
        $fixture->principalReachability->shouldReceive('canAccess')->twice()->andReturnTrue();
        $fixture->policyEvaluator->shouldReceive('evaluate')->twice()->andReturn(true, false);
        $fixture->allowStepUp();
        $connectGateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $query = new GetBankAccounts($fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $connectGateway);
        $connectGateway->shouldReceive('supportedOnboardingCountries')->once()->andReturn([CountryCode::CANADA, CountryCode::JAPAN]);
        $input = new GetBankAccountsInput($fixture->account->accountIdentifier(), $fixture->principalId);
        $output = new GetBankAccountsOutput();
        $query->process($input, $output);
        self::assertSame(['canReceivePayout' => false, 'bankAccounts' => [], 'onboardingCountryCodes' => ['CA', 'JP']], $output->toArray());
        $this->expectException(UnauthorizedException::class);
        $query->process($input, new GetBankAccountsOutput());
    }

    #[Group('useDb')]
    public function testReturnsOnlyMaskedActiveBanksOfTheAuthorizedAccountAndIndependentCapability(): void
    {
        $fixture = new PaymentCardFixture();
        CreateAccount::create((string) $fixture->account->accountIdentifier());
        CreateMonetizationAccount::create((string) $fixture->accountId, ['account_id' => (string) $fixture->account->accountIdentifier(), 'capabilities' => '["receive_payout"]']);
        $principal = new Principal($fixture->principalId, $fixture->identityId, $fixture->account->accountIdentifier(), PrincipalStatus::ACTIVE);
        $fixture->principalRepository->shouldReceive('findById')->once()->with($fixture->principalId)->andReturn($principal);
        $fixture->principalReachability->shouldReceive('canAccess')->once()->andReturnTrue();
        $fixture->policyEvaluator->shouldReceive('evaluate')->once()->with($principal, Action::BANK_ACCOUNT_MANAGE, Mockery::on(static fn (Resource $resource): bool => $resource->type() === ResourceType::BANK_ACCOUNT && (string) $resource->accountIdentifier() === (string) $fixture->account->accountIdentifier()))->andReturnTrue();
        $fixture->allowStepUp();
        $id = StrTestHelper::generateUuid();
        CreatePayoutAccount::create($id, ['monetization_account_id' => (string) $fixture->accountId, 'bank_name' => 'Test Bank', 'last4' => '6789', 'currency' => 'usd']);
        CreatePayoutAccount::create(StrTestHelper::generateUuid(), ['monetization_account_id' => (string) $fixture->accountId, 'status' => 'inactive']);
        CreatePayoutAccount::create(StrTestHelper::generateUuid());
        $connectGateway = PaymentCardFixture::mock(ConnectGatewayInterface::class);
        $query = new GetBankAccounts($fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $connectGateway);
        $output = new GetBankAccountsOutput();
        $query->process(new GetBankAccountsInput($fixture->account->accountIdentifier(), $fixture->principalId), $output);
        self::assertSame(['canReceivePayout' => true, 'bankAccounts' => [['payoutAccountIdentifier' => $id, 'bankName' => 'Test Bank', 'last4' => '6789', 'currency' => 'usd', 'isDefault' => false]]], $output->toArray());
    }
}
