<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Infrastructure\Service;

use Application\Http\Client\StripeClient\CreateAccountLink\CreateAccountLinkRequest;
use Application\Http\Client\StripeClient\CreateAccountLink\CreateAccountLinkResponse;
use Application\Http\Client\StripeClient\CreateConnectedAccount\CreateConnectedAccountResponse;
use Application\Http\Client\StripeClient\RetrieveAccount\RetrieveAccountRequest;
use Application\Http\Client\StripeClient\RetrieveAccount\RetrieveAccountResponse;
use Application\Http\Client\StripeClient\StripeClient;
use Illuminate\Contracts\Container\BindingResolutionException;
use Mockery;
use Mockery\MockInterface;
use Psr\Log\LoggerInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\ConnectAccountStatus;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Account\Infrastructure\Service\ConnectGateway;
use Source\Shared\Domain\ValueObject\CountryCode;
use Source\Shared\Domain\ValueObject\Email;
use Stripe\Exception\InvalidRequestException;
use Tests\TestCase;

class ConnectGatewayTest extends TestCase
{
    /**
     * 正常系: createConnectedAccount で Stripe Connected Account が作成されること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testCreateConnectedAccountSuccess(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('createConnectedAccount')
            ->once()
            ->andReturn(new CreateConnectedAccountResponse('acct_test123456'));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $email = new Email('test-connect@example.com');
        $country = CountryCode::JAPAN;

        $accountId = $gateway->createConnectedAccount($email, $country);

        $this->assertStringStartsWith('acct_', (string) $accountId);
    }

    /**
     * 異常系: createConnectedAccount で Stripe API エラー時に StripeConnectException がスローされること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testCreateConnectedAccountThrowsStripeConnectExceptionOnApiError(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('createConnectedAccount')
            ->once()
            ->andThrow(InvalidRequestException::factory('Invalid country', 400));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $this->expectException(StripeConnectException::class);
        $this->expectExceptionMessage('Failed to create connected account:');

        $gateway->createConnectedAccount(new Email('test@example.com'), CountryCode::AFGHANISTAN);
    }

    /**
     * 正常系: createAccountLink で Account Link が作成されること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testCreateAccountLinkSuccess(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('createAccountLink')
            ->once()
            ->withArgs(static fn (CreateAccountLinkRequest $request): bool => $request->accountId() === 'acct_test123456' && $request->returnUrl() === 'https://front.example.com/admin/monetization/bank-accounts' && $request->refreshUrl() === $request->returnUrl())
            ->andReturn(new CreateAccountLinkResponse('https://connect.stripe.com/setup/test123'));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $accountId = new ConnectedAccountId('acct_test123456');
        config(['app.frontend_url' => 'https://front.example.com/']);

        $url = $gateway->createAccountLink($accountId);

        $this->assertNotEmpty($url);
        $this->assertStringStartsWith('https://connect.stripe.com/', $url);
    }

    /**
     * 異常系: createAccountLink で Stripe API エラー時に StripeConnectException がスローされること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testCreateAccountLinkThrowsStripeConnectExceptionOnApiError(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('createAccountLink')
            ->once()
            ->andThrow(InvalidRequestException::factory('Invalid account', 400));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $this->expectException(StripeConnectException::class);
        $this->expectExceptionMessage('Failed to create account link.');

        $accountId = new ConnectedAccountId('acct_test123456');
        $gateway->createAccountLink($accountId);
    }

    /**
     * 正常系: getAccountStatus で details_submitted が false の場合、PENDING が返されること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testGetAccountStatusReturnsPendingWhenDetailsNotSubmitted(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('retrieveAccount')
            ->once()
            ->withArgs(static fn (RetrieveAccountRequest $request) => $request->accountId() === 'acct_test123456')
            ->andReturn(new RetrieveAccountResponse(
                detailsSubmitted: false,
                disabledReason: null,
                chargesEnabled: false,
                payoutsEnabled: false,
            ));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $accountId = new ConnectedAccountId('acct_test123456');
        $status = $gateway->getAccountStatus($accountId);

        $this->assertSame(ConnectAccountStatus::PENDING, $status);
    }

    /**
     * 正常系: getAccountStatus で disabled_reason がある場合、RESTRICTED が返されること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testGetAccountStatusReturnsRestrictedWhenDisabledReasonExists(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('retrieveAccount')
            ->once()
            ->withArgs(static fn (RetrieveAccountRequest $request) => $request->accountId() === 'acct_test123456')
            ->andReturn(new RetrieveAccountResponse(
                detailsSubmitted: true,
                disabledReason: 'requirements.past_due',
                chargesEnabled: false,
                payoutsEnabled: false,
            ));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $accountId = new ConnectedAccountId('acct_test123456');
        $status = $gateway->getAccountStatus($accountId);

        $this->assertSame(ConnectAccountStatus::RESTRICTED, $status);
    }

    /**
     * 正常系: getAccountStatus で charges と payouts が有効な場合、ENABLED が返されること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testGetAccountStatusReturnsEnabledWhenFullyEnabled(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('retrieveAccount')
            ->once()
            ->withArgs(static fn (RetrieveAccountRequest $request) => $request->accountId() === 'acct_test123456')
            ->andReturn(new RetrieveAccountResponse(
                detailsSubmitted: true,
                disabledReason: null,
                chargesEnabled: true,
                payoutsEnabled: true,
            ));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $accountId = new ConnectedAccountId('acct_test123456');
        $status = $gateway->getAccountStatus($accountId);

        $this->assertSame(ConnectAccountStatus::ENABLED, $status);
    }

    /**
     * 正常系: getAccountStatus で charges か payouts が無効な場合、RESTRICTED が返されること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testGetAccountStatusReturnsRestrictedWhenPartiallyEnabled(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('retrieveAccount')
            ->once()
            ->withArgs(static fn (RetrieveAccountRequest $request) => $request->accountId() === 'acct_test123456')
            ->andReturn(new RetrieveAccountResponse(
                detailsSubmitted: true,
                disabledReason: null,
                chargesEnabled: true,
                payoutsEnabled: false,
            ));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $accountId = new ConnectedAccountId('acct_test123456');
        $status = $gateway->getAccountStatus($accountId);

        $this->assertSame(ConnectAccountStatus::RESTRICTED, $status);
    }

    /**
     * 異常系: getAccountStatus で Stripe API エラー時に StripeConnectException がスローされること.
     *
     * @return void
     * @throws BindingResolutionException
     */
    public function testGetAccountStatusThrowsStripeConnectExceptionOnApiError(): void
    {
        $mockStripeClient = Mockery::mock(StripeClient::class);
        $mockStripeClient->shouldReceive('retrieveAccount')
            ->once()
            ->andThrow(InvalidRequestException::factory('Account not found', 404));

        $this->app()->instance(StripeClient::class, $mockStripeClient);

        $gateway = $this->app()->make(ConnectGatewayInterface::class);

        $this->expectException(StripeConnectException::class);
        $this->expectExceptionMessage('Failed to get account status:');

        $accountId = new ConnectedAccountId('acct_test123456');
        $gateway->getAccountStatus($accountId);
    }

    public function testCreateLoginLinkForTheExactConnectedAccount(): void
    {
        $stripeClient = Mockery::mock(StripeClient::class);
        $stripeClient->shouldReceive('createLoginLink')->once()->with('acct_test123456')->andReturn('https://connect.stripe.com/express/login/test');
        $this->app()->instance(StripeClient::class, $stripeClient);
        $gateway = $this->app()->make(ConnectGatewayInterface::class);
        self::assertSame('https://connect.stripe.com/express/login/test', $gateway->createLoginLink(new ConnectedAccountId('acct_test123456')));
    }

    public function testLoginLinkFailureDoesNotExposeProviderMessage(): void
    {
        $stripeClient = Mockery::mock(StripeClient::class);
        $stripeClient->shouldReceive('createLoginLink')->once()->andThrow(InvalidRequestException::factory('https://connect.stripe.com/secret', 400));
        $this->app()->instance(StripeClient::class, $stripeClient);
        $gateway = $this->app()->make(ConnectGatewayInterface::class);
        $this->expectException(StripeConnectException::class);
        $this->expectExceptionMessage('Failed to create login link.');
        $gateway->createLoginLink(new ConnectedAccountId('acct_test123456'));
    }

    public function testOnboardingLinkNeverAppearsInLogs(): void
    {
        config(['app.frontend_url' => 'https://front.example.com']);
        /** @var StripeClient&MockInterface $stripeClient */
        $stripeClient = Mockery::mock(StripeClient::class);
        $stripeClient->shouldReceive('createAccountLink')->once()->andReturn(new CreateAccountLinkResponse('https://connect.stripe.com/secret'));
        /** @var LoggerInterface&MockInterface $logger */
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('info')->once()->with('Stripe Account Link created', ['account_id' => 'acct_test123456']);
        $gateway = new ConnectGateway($stripeClient, $logger);
        self::assertSame('https://connect.stripe.com/secret', $gateway->createAccountLink(new ConnectedAccountId('acct_test123456')));
    }
}
