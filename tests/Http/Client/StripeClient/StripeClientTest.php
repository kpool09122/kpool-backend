<?php

declare(strict_types=1);

namespace Tests\Http\Client\StripeClient;

use Application\Http\Client\StripeClient\CreateAccountLink\CreateAccountLinkRequest;
use Application\Http\Client\StripeClient\CreateConnectedAccount\CreateConnectedAccountRequest;
use Application\Http\Client\StripeClient\CreatePaymentIntent\CreatePaymentIntentRequest;
use Application\Http\Client\StripeClient\StripeClient;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

class StripeClientTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testCreatesV2ConnectedAccountAndHostedOnboardingLink(): void
    {
        $originalHttpClient = ApiRequestor::httpClient();
        /** @var ClientInterface&MockInterface $httpClient */
        $httpClient = Mockery::mock(ClientInterface::class);
        $returnUrl = 'https://front.example.com/admin/monetization/bank-accounts';
        $httpClient->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn (string $method, string $url, array $headers, array $params): bool => $method === 'post'
                && $url === 'https://api.stripe.com/v2/core/accounts'
                && $params === [
                    'contact_email' => 'registered@example.com',
                    'identity' => ['country' => 'jp'],
                    'dashboard' => 'express',
                    'defaults' => ['responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application']],
                    'configuration' => [
                        'merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]],
                        'recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]]],
                    ],
                ])
            ->andReturn(['{"id":"acct_v2_fixture","object":"v2.core.account"}', 200, []]);
        $httpClient->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn (string $method, string $url, array $headers, array $params): bool => $method === 'post'
                && $url === 'https://api.stripe.com/v2/core/account_links'
                && $params === [
                    'account' => 'acct_v2_fixture',
                    'use_case' => [
                        'type' => 'account_onboarding',
                        'account_onboarding' => ['refresh_url' => $returnUrl, 'return_url' => $returnUrl],
                    ],
                ])
            ->andReturn(['{"object":"v2.core.account_link","url":"https://accounts.stripe.com/r/acct_v2_fixture#alu_fixture"}', 200, []]);
        ApiRequestor::setHttpClient($httpClient);

        try {
            $stripeClient = new StripeClient('sk_test_fixture');
            $account = $stripeClient->createConnectedAccount(new CreateConnectedAccountRequest('registered@example.com', 'JP'));
            $link = $stripeClient->createAccountLink(new CreateAccountLinkRequest($account->id(), $returnUrl, $returnUrl));

            self::assertSame('acct_v2_fixture', $account->id());
            self::assertSame('https://accounts.stripe.com/r/acct_v2_fixture#alu_fixture', $link->url());
        } finally {
            ApiRequestor::setHttpClient($originalHttpClient);
        }
    }

    public function testReissuesOnboardingLinkForExistingV1Account(): void
    {
        $originalHttpClient = ApiRequestor::httpClient();
        /** @var ClientInterface&MockInterface $httpClient */
        $httpClient = Mockery::mock(ClientInterface::class);
        $returnUrl = 'https://front.example.com/admin/monetization/bank-accounts';
        $httpClient->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn (string $method, string $url): bool => $method === 'post' && $url === 'https://api.stripe.com/v2/core/account_links')
            ->andReturn(['{"error":{"type":"invalid_request_error","code":"v1_account_instead_of_v2_account","message":"Use v1 Account Links"}}', 400, []]);
        $httpClient->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn (string $method, string $url, array $headers, array $params): bool => $method === 'post'
                && $url === 'https://api.stripe.com/v1/account_links'
                && $params === [
                    'account' => 'acct_v1_fixture',
                    'refresh_url' => $returnUrl,
                    'return_url' => $returnUrl,
                    'type' => 'account_onboarding',
                ])
            ->andReturn(['{"object":"account_link","url":"https://connect.stripe.com/setup/fixture"}', 200, []]);
        ApiRequestor::setHttpClient($httpClient);

        try {
            $stripeClient = new StripeClient('sk_test_fixture');
            $link = $stripeClient->createAccountLink(new CreateAccountLinkRequest('acct_v1_fixture', $returnUrl, $returnUrl));
            self::assertSame('https://connect.stripe.com/setup/fixture', $link->url());
        } finally {
            ApiRequestor::setHttpClient($originalHttpClient);
        }
    }

    public function testReadsTransferCountriesFromThePlatformsCountrySpec(): void
    {
        $originalHttpClient = ApiRequestor::httpClient();
        /** @var ClientInterface&MockInterface $httpClient */
        $httpClient = Mockery::mock(ClientInterface::class);
        $httpClient->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn (string $method, string $url): bool => $method === 'get' && $url === 'https://api.stripe.com/v1/account')
            ->andReturn(['{"id":"acct_platform","object":"account","country":"JP"}', 200, []]);
        $httpClient->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn (string $method, string $url): bool => $method === 'get' && $url === 'https://api.stripe.com/v1/country_specs/JP')
            ->andReturn(['{"id":"JP","object":"country_spec","supported_transfer_countries":["JP","CA"]}', 200, []]);
        ApiRequestor::setHttpClient($httpClient);

        try {
            self::assertSame(['JP', 'CA'], (new StripeClient('sk_test_fixture'))->supportedTransferCountries());
        } finally {
            ApiRequestor::setHttpClient($originalHttpClient);
        }
    }

    public function testPaymentIntentUsesEndiveVersionAndSupportedPaymentMethodRestriction(): void
    {
        $originalHttpClient = ApiRequestor::httpClient();
        /** @var ClientInterface&MockInterface $httpClient */
        $httpClient = Mockery::mock(ClientInterface::class);
        $httpClient->shouldReceive('request')->once()
            ->withArgs(function (string $method, string $url, $headers, $params): bool {
                self::assertIsArray($headers);
                self::assertIsArray($params);
                self::assertSame('post', $method);
                self::assertSame('https://api.stripe.com/v1/payment_intents', $url);
                self::assertContains('Stripe-Version: 2026-09-30.endive', $headers);
                self::assertArrayNotHasKey('payment_method_types', $params);
                self::assertSame(['card'], $params['allowed_payment_method_types']);
                self::assertSame('manual', $params['capture_method']);
                self::assertSame('true', $params['confirm']);
                self::assertSame('true', $params['off_session']);
                self::assertSame('pm_test', $params['payment_method']);

                return true;
            })->andReturn([
                '{"id":"pi_test","object":"payment_intent","status":"requires_capture"}',
                200,
                [],
            ]);

        ApiRequestor::setHttpClient($httpClient);

        try {
            $response = (new StripeClient('sk_test_fixture'))->createPaymentIntent(new CreatePaymentIntentRequest(
                amount: 1000,
                currency: 'jpy',
                customerId: 'cus_test',
                paymentMethodId: 'pm_test',
                paymentMethodTypes: ['card'],
            ));

            self::assertSame('pi_test', $response->id());
            self::assertSame('requires_capture', $response->status());
        } finally {
            ApiRequestor::setHttpClient($originalHttpClient);
        }
    }
}
