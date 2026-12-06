<?php

declare(strict_types=1);

namespace Tests\Identity\Application\UseCase\Command\StartStepUpWithSocial;

use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Source\Identity\Application\Service\OAuthStateGeneratorInterface;
use Source\Identity\Application\Service\OAuthStateSession;
use Source\Identity\Application\Service\OAuthStateStorageServiceInterface;
use Source\Identity\Application\Service\StepUpOAuthSessionStorageServiceInterface;
use Source\Identity\Application\UseCase\Command\StartStepUpWithSocial\StartStepUpWithSocial;
use Source\Identity\Application\UseCase\Command\StartStepUpWithSocial\StartStepUpWithSocialInput;
use Source\Identity\Application\UseCase\Command\StartStepUpWithSocial\StartStepUpWithSocialInterface;
use Source\Identity\Application\UseCase\Command\StartStepUpWithSocial\StartStepUpWithSocialOutput;
use Source\Identity\Domain\Entity\Identity;
use Source\Identity\Domain\Entity\PasskeyCredential;
use Source\Identity\Domain\Exception\StepUpSocialAuthenticationFailedException;
use Source\Identity\Domain\Repository\IdentityRepositoryInterface;
use Source\Identity\Domain\Repository\PasskeyCredentialRepositoryInterface;
use Source\Identity\Domain\Service\SocialOAuthServiceInterface;
use Source\Identity\Domain\ValueObject\IdentityName;
use Source\Identity\Domain\ValueObject\OAuthState;
use Source\Identity\Domain\ValueObject\SocialConnection;
use Source\Identity\Domain\ValueObject\SocialProvider;
use Source\Identity\Domain\ValueObject\StepUpOAuthSession;
use Source\Identity\Domain\ValueObject\StepUpReturnDestination;
use Source\Shared\Domain\ValueObject\Email;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Source\Shared\Domain\ValueObject\Language;
use Tests\TestCase;

class StartStepUpWithSocialTest extends TestCase
{
    private const string IDENTITY_ID = '123e4567-e89b-72d3-a456-426614174001';

    public function testItIsBound(): void
    {
        $this->bindDependencies($this->identity(), []);

        $this->assertInstanceOf(StartStepUpWithSocial::class, $this->app()->make(StartStepUpWithSocialInterface::class));
    }

    /** @return array<string, array{StepUpReturnDestination, string}> */
    public static function returnDestinations(): array
    {
        return [
            'passkeys' => [StepUpReturnDestination::PASSKEYS, '/settings/passkeys?stepUp=complete'],
            'withdrawal' => [StepUpReturnDestination::WITHDRAWAL, '/settings/withdrawal?stepUp=complete'],
            'external connections' => [StepUpReturnDestination::EXTERNAL_CONNECTIONS, '/admin/user/external-connections'],
            'authorization' => [StepUpReturnDestination::AUTHORIZATION, '/auth/oauth/authorize?stepUp=complete'],
            'payment cards' => [StepUpReturnDestination::PAYMENT_CARDS, '/admin/monetization'],
            'bank accounts' => [StepUpReturnDestination::BANK_ACCOUNTS, '/admin/monetization/bank-accounts'],
        ];
    }

    #[DataProvider('returnDestinations')]
    public function testItStartsReauthenticationForALinkedProviderWhenNoPasskeyExists(StepUpReturnDestination $destination, string $returnTo): void
    {
        $generatedState = new OAuthStateSession(new OAuthState('generated-state'), new DateTimeImmutable('+10 minutes'));
        /** @var MockInterface&OAuthStateStorageServiceInterface $oAuthStateStorageService */
        $oAuthStateStorageService = Mockery::mock(OAuthStateStorageServiceInterface::class);
        $oAuthStateStorageService->shouldReceive('store')->once()->with(Mockery::on(
            static fn (OAuthStateSession $session): bool => (string) $session->state === 'step-up-generated-state',
        ));
        /** @var MockInterface&StepUpOAuthSessionStorageServiceInterface $sessions */
        $sessions = Mockery::mock(StepUpOAuthSessionStorageServiceInterface::class);
        $sessions->shouldReceive('store')->once()->with(
            Mockery::on(static fn (OAuthState $state): bool => (string) $state === 'step-up-generated-state'),
            Mockery::on(
                static fn (StepUpOAuthSession $session): bool => (string) $session->identityIdentifier === self::IDENTITY_ID
                && $session->provider === SocialProvider::GOOGLE
                && $session->returnTo === $returnTo,
            ),
        );
        /** @var MockInterface&SocialOAuthServiceInterface $oauth */
        $oauth = Mockery::mock(SocialOAuthServiceInterface::class);
        $oauth->shouldReceive('buildRedirectUrl')->once()->with(
            SocialProvider::GOOGLE,
            Mockery::on(static fn (OAuthState $state): bool => (string) $state === 'step-up-generated-state'),
        )->andReturn('https://accounts.example.test/authorize');
        $this->bindDependencies($this->identity(), [], $oAuthStateStorageService, $sessions, $oauth, $generatedState);

        $output = new StartStepUpWithSocialOutput();
        $this->app()->make(StartStepUpWithSocialInterface::class)->process($this->input($destination), $output);

        $this->assertArrayHasKey('redirectUrl', $output->toArray());
        self::assertTrue(array_key_exists('redirectUrl', $output->toArray()));
        $this->assertSame('https://accounts.example.test/authorize', $output->toArray()['redirectUrl']);
    }

    public function testItRejectsAnUnlinkedProvider(): void
    {
        $this->bindDependencies($this->identity([new SocialConnection(SocialProvider::LINE, 'line-user')]), []);

        $this->expectException(StepUpSocialAuthenticationFailedException::class);
        $this->app()->make(StartStepUpWithSocialInterface::class)->process($this->input(), new StartStepUpWithSocialOutput());
    }

    public function testItAllowsLinkedSocialStepUpWhenAPasskeyAlreadyExists(): void
    {
        /** @var MockInterface&PasskeyCredential $credential */
        $credential = Mockery::mock(PasskeyCredential::class);
        $this->bindDependencies($this->identity(), [$credential]);

        $output = new StartStepUpWithSocialOutput();
        $this->app()->make(StartStepUpWithSocialInterface::class)->process($this->input(), $output);

        $this->assertArrayHasKey('redirectUrl', $output->toArray());
    }

    /** @param PasskeyCredential[] $credentials */
    private function bindDependencies(
        ?Identity $identity,
        array $credentials,
        ?OAuthStateStorageServiceInterface $oAuthStateStorageService = null,
        ?StepUpOAuthSessionStorageServiceInterface $sessions = null,
        ?SocialOAuthServiceInterface $oauth = null,
        ?OAuthStateSession $generatedState = null,
    ): void {
        $identityRepository = Mockery::mock(IdentityRepositoryInterface::class);
        $identityRepository->shouldReceive('findById')->zeroOrMoreTimes()->andReturn($identity);
        $passkeyCredentialRepository = Mockery::mock(PasskeyCredentialRepositoryInterface::class);
        $passkeyCredentialRepository->shouldReceive('findByIdentityIdentifier')->zeroOrMoreTimes()->andReturn($credentials);
        $oAuthStateStorageService ??= Mockery::mock(OAuthStateStorageServiceInterface::class);
        $sessions ??= Mockery::mock(StepUpOAuthSessionStorageServiceInterface::class);
        $oauth ??= Mockery::mock(SocialOAuthServiceInterface::class);
        foreach ([$oAuthStateStorageService, $sessions, $oauth] as $mock) {
            if ($mock instanceof MockInterface) {
                $mock->shouldIgnoreMissing();
            }
        }
        $generator = Mockery::mock(OAuthStateGeneratorInterface::class);
        $generator->shouldReceive('generate')->zeroOrMoreTimes()->andReturn($generatedState ?? new OAuthStateSession(new OAuthState('state'), new DateTimeImmutable('+10 minutes')));

        $this->app()->instance(IdentityRepositoryInterface::class, $identityRepository);
        $this->app()->instance(PasskeyCredentialRepositoryInterface::class, $passkeyCredentialRepository);
        $this->app()->instance(OAuthStateStorageServiceInterface::class, $oAuthStateStorageService);
        $this->app()->instance(StepUpOAuthSessionStorageServiceInterface::class, $sessions);
        $this->app()->instance(SocialOAuthServiceInterface::class, $oauth);
        $this->app()->instance(OAuthStateGeneratorInterface::class, $generator);
    }

    private function input(StepUpReturnDestination $destination = StepUpReturnDestination::WITHDRAWAL): StartStepUpWithSocialInput
    {
        return new StartStepUpWithSocialInput(new IdentityIdentifier(self::IDENTITY_ID), SocialProvider::GOOGLE, $destination);
    }

    /** @param SocialConnection[]|null $connections */
    private function identity(?array $connections = null): Identity
    {
        return new Identity(new IdentityIdentifier(self::IDENTITY_ID), new IdentityName('test-user'), new Email('test@example.com'), Language::JAPANESE, null, new DateTimeImmutable(), $connections ?? [new SocialConnection(SocialProvider::GOOGLE, 'google-user')]);
    }
}
