<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\PrepareCardRegistration;

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Application\Service\CardRegistrationPreparation;
use Source\Monetization\Account\Application\Service\VerifiedCard;
use Source\Monetization\Account\Application\UseCase\Command\PrepareCardRegistration\PrepareCardRegistration;
use Source\Monetization\Account\Application\UseCase\Command\PrepareCardRegistration\PrepareCardRegistrationInput;
use Source\Monetization\Account\Application\UseCase\Command\PrepareCardRegistration\PrepareCardRegistrationOutput;
use Source\Monetization\Account\Domain\Entity\PaymentMethod;
use Source\Monetization\Account\Domain\Repository\PaymentMethodRepositoryInterface;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodMeta;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodType;
use Source\Monetization\Account\Domain\ValueObject\SetupIntentIdentifier;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Tests\Helper\PaymentCardFixture;
use Tests\Helper\StrTestHelper;

class PrepareCardRegistrationTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testRejectsMissingAccountBeforeExternalSideEffects(): void
    {
        $fixture = new PaymentCardFixture();
        $fixture->monetizationAccountRepository->shouldReceive('findByAccountIdentifier')->once()->andReturnNull();
        $useCase = new PrepareCardRegistration($fixture->monetizationAccountRepository, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $fixture->cardGateway, PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class));
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new PrepareCardRegistrationInput($fixture->account->accountIdentifier(), $fixture->principalId, new ExternalPaymentMethodId('pm_new12345')), new PrepareCardRegistrationOutput());
    }

    public function testRejectsDeniedPermissionBeforeExternalSideEffects(): void
    {
        $fixture = new PaymentCardFixture();
        $fixture->allowAuthorization(Action::CARD_REGISTRATION_PREPARE, false);
        $useCase = new PrepareCardRegistration($fixture->monetizationAccountRepository, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $fixture->cardGateway, PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class));
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new PrepareCardRegistrationInput($fixture->account->accountIdentifier(), $fixture->principalId, new ExternalPaymentMethodId('pm_new12345')), new PrepareCardRegistrationOutput());
    }

    public function testRejectsMissingStepUpBeforeExternalSideEffects(): void
    {
        $fixture = new PaymentCardFixture();
        $fixture->allowAuthorization(Action::CARD_REGISTRATION_PREPARE);
        $fixture->stepUpAuthenticationStorageService->shouldReceive('requireValid')->once()->andThrow(new StepUpAuthenticationRequiredException());
        $useCase = new PrepareCardRegistration($fixture->monetizationAccountRepository, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $fixture->cardGateway, PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class));
        $this->expectException(StepUpAuthenticationRequiredException::class);
        $useCase->process(new PrepareCardRegistrationInput($fixture->account->accountIdentifier(), $fixture->principalId, new ExternalPaymentMethodId('pm_new12345')), new PrepareCardRegistrationOutput());
    }

    public function testCreatesAndPersistsCustomerBeforeCreatingSetupIntent(): void
    {
        $fixture = new PaymentCardFixture(false);
        $fixture->allowAuthorization(Action::CARD_REGISTRATION_PREPARE);
        $fixture->allowStepUp();
        $customerId = new PaymentCustomerId('cus_test123');
        $paymentMethodId = new ExternalPaymentMethodId('pm_new12345');
        $fixture->cardGateway->shouldReceive('getUnattachedCard')->once()->with($paymentMethodId)
            ->andReturn(new VerifiedCard($paymentMethodId, new PaymentMethodMeta(), 'fixture'));
        $preparation = new CardRegistrationPreparation(new SetupIntentIdentifier('seti_test123'), 'secret_test');
        $fixture->cardGateway->shouldReceive('createCustomer')->with($fixture->accountId)->once()->ordered()->andReturn($customerId);
        $fixture->monetizationAccountRepository->shouldReceive('save')->with($fixture->account)->once();
        $fixture->cardGateway->shouldReceive('prepareRegistration')->with($customerId, $paymentMethodId)->once()->ordered()->andReturn($preparation);
        $useCase = new PrepareCardRegistration($fixture->monetizationAccountRepository, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $fixture->cardGateway, PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class));
        $output = new PrepareCardRegistrationOutput();
        $useCase->process(new PrepareCardRegistrationInput($fixture->account->accountIdentifier(), $fixture->principalId, $paymentMethodId), $output);
        self::assertSame($customerId, $fixture->account->stripeCustomerId());
        self::assertSame(['setupIntentIdentifier' => 'seti_test123', 'clientSecret' => 'secret_test'], $output->toArray());
    }

    /** @return iterable<string, array{int, string, bool}> */
    public static function duplicateCases(): iterable
    {
        yield 'same expiry' => [2030, 'fixture', true];
        yield 'older expiry' => [2029, 'fixture', true];
        yield 'renewed expiry' => [2031, 'fixture', true];
        yield 'same last four but different card' => [2031, 'different', false];
    }

    #[DataProvider('duplicateCases')]
    public function testChecksForDuplicateBeforePreparingSetupIntent(int $year, string $fingerprint, bool $alreadyRegistered): void
    {
        $fixture = new PaymentCardFixture();
        $fixture->allowAuthorization(Action::CARD_REGISTRATION_PREPARE);
        $fixture->allowStepUp();
        $customerId = $fixture->account->stripeCustomerId();
        self::assertNotNull($customerId);
        $paymentMethodId = new ExternalPaymentMethodId('pm_new12345');
        $savedId = new ExternalPaymentMethodId('pm_saved12345');
        $savedMeta = new PaymentMethodMeta('visa', '4242', 12, 2030);
        $saved = new PaymentMethod(new PaymentMethodIdentifier(StrTestHelper::generateUuid()), $fixture->accountId, $savedId, PaymentMethodType::CARD, $savedMeta);
        $repository = PaymentCardFixture::mock(PaymentMethodRepositoryInterface::class);
        $repository->shouldReceive('findByMonetizationAccountId')->once()->with($fixture->accountId)->andReturn([$saved]);
        $fixture->cardGateway->shouldReceive('getUnattachedCard')->once()->with($paymentMethodId)
            ->andReturn(new VerifiedCard($paymentMethodId, new PaymentMethodMeta('visa', '4242', 12, $year), $fingerprint));
        $fixture->cardGateway->shouldReceive('findAttachedCard')->once()->with($customerId, $savedId)
            ->andReturn(new VerifiedCard($savedId, $savedMeta, 'fixture'));
        if (! $alreadyRegistered) {
            $fixture->cardGateway->shouldReceive('prepareRegistration')->once()->with($customerId, $paymentMethodId)
                ->andReturn(new CardRegistrationPreparation(new SetupIntentIdentifier('seti_test123'), 'secret_test'));
        }

        $useCase = new PrepareCardRegistration($fixture->monetizationAccountRepository, $fixture->principalRepository, $fixture->principalReachability, $fixture->policyEvaluator, $fixture->stepUpAuthenticationStorageService, $fixture->cardGateway, $repository);
        $output = new PrepareCardRegistrationOutput();
        $useCase->process(new PrepareCardRegistrationInput($fixture->account->accountIdentifier(), $fixture->principalId, $paymentMethodId), $output);
        self::assertSame($alreadyRegistered, $output->isAlreadyRegistered());
        if (! $alreadyRegistered) {
            self::assertSame(
                ['setupIntentIdentifier' => 'seti_test123', 'clientSecret' => 'secret_test'],
                $output->toArray(),
            );
        }
    }
}
