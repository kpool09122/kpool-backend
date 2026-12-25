<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Infrastructure\Service;

use Application\Http\Client\StripeClient\StripeClient;
use DateTimeImmutable;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;
use Source\Monetization\Prepaid\Infrastructure\Service\PrepaidTopUpGateway;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\Helper\PaymentCardFixture;
use Tests\Helper\PrepaidTopUpFixture;
use Throwable;

class PrepaidTopUpGatewayTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /** @return iterable<string, array{string, TopUpPaymentStatus, int}> */
    public static function statuses(): iterable
    {
        yield '3ds' => ['requires_action', TopUpPaymentStatus::REQUIRES_ACTION, 200];
        yield 'processing' => ['processing', TopUpPaymentStatus::PENDING, 200];
        yield 'success awaits ledger' => ['succeeded', TopUpPaymentStatus::PENDING, 200];
        yield 'declined' => ['requires_payment_method', TopUpPaymentStatus::REJECTED, 402];
        yield 'canceled' => ['canceled', TopUpPaymentStatus::REJECTED, 200];
    }

    #[DataProvider('statuses')]
    public function testCreatesOnSessionAutomaticPaymentWithStableKeyAndMapsStatus(string $status, TopUpPaymentStatus $expected, int $httpStatus): void
    {
        $topUp = PrepaidTopUpFixture::create();
        $client = PaymentCardFixture::mock(ClientInterface::class);
        $client->shouldReceive('request')->once()->ordered()->withArgs(static fn (string $method, string $url): bool => $method === 'get' && str_ends_with($url, '/payment_methods/pm_test123'))
            ->andReturn(['{"id":"pm_test123","object":"payment_method","customer":"cus_test123","type":"card"}', 200, []]);
        $intent = ['id' => 'pi_test123', 'object' => 'payment_intent', 'amount' => 1000, 'currency' => 'usd', 'customer' => 'cus_test123', 'payment_method' => 'pm_test123', 'status' => $status, 'client_secret' => 'test_secret', 'metadata' => ['prepaid_top_up_id' => (string) $topUp->topUpIdentifier()]];
        $body = $httpStatus === 402 ? ['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'sensitive provider message', 'payment_intent' => $intent]] : $intent;
        $client->shouldReceive('request')->once()->ordered()->withArgs(static function (string $method, string $url, array $headers, array $params) use ($topUp): bool {
            self::assertSame('post', $method);
            self::assertStringEndsWith('/payment_intents', $url);
            self::assertContains('Idempotency-Key: prepaid-top-up-' . $topUp->topUpIdentifier(), $headers);
            self::assertSame(1000, $params['amount']);
            self::assertSame('usd', $params['currency']);
            self::assertSame('cus_test123', $params['customer']);
            self::assertSame('pm_test123', $params['payment_method']);
            self::assertSame(['card'], $params['allowed_payment_method_types']);
            self::assertSame('automatic', $params['capture_method']);
            self::assertSame('true', $params['confirm']);
            self::assertSame('false', $params['off_session']);
            self::assertSame('true', $params['use_stripe_sdk']);

            return true;
        })->andReturn([json_encode($body, JSON_THROW_ON_ERROR), $httpStatus, []]);
        $old = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($client);

        try {
            $result = (new PrepaidTopUpGateway(new StripeClient('test_key')))->startOrResume($topUp);
            self::assertSame('pi_test123', (string) $result->paymentIntentId);
            self::assertSame($expected, $result->status);
            self::assertSame($expected === TopUpPaymentStatus::REQUIRES_ACTION ? 'test_secret' : null, $result->clientSecret);
        } finally {
            ApiRequestor::setHttpClient($old);
        }
    }

    /** @return iterable<string, array{string, class-string<Throwable>}> */
    public static function invalidProviderResults(): iterable
    {
        yield 'card belongs to another customer' => ['foreign_card', InvalidPaymentMethodException::class];
        yield 'card detached' => ['detached_card', InvalidPaymentMethodException::class];
        yield 'not a card' => ['wrong_type', InvalidPaymentMethodException::class];
        yield 'intent foreign customer' => ['foreign_intent', PrepaidTopUpGatewayException::class];
        yield 'intent wrong amount' => ['amount', PrepaidTopUpGatewayException::class];
        yield 'intent wrong currency' => ['currency', PrepaidTopUpGatewayException::class];
        yield 'intent wrong card' => ['intent_card', PrepaidTopUpGatewayException::class];
        yield 'intent wrong metadata' => ['metadata', PrepaidTopUpGatewayException::class];
        yield 'missing action secret' => ['secret', PrepaidTopUpGatewayException::class];
        yield 'empty action secret' => ['empty_secret', PrepaidTopUpGatewayException::class];
        yield 'invalid intent identifier' => ['intent_id', PrepaidTopUpGatewayException::class];
        yield 'unexpected intent status' => ['status', PrepaidTopUpGatewayException::class];
        yield 'invalid response body' => ['malformed', PrepaidTopUpGatewayException::class];
        yield 'connection loss' => ['connection', PrepaidTopUpGatewayException::class];
    }

    /** @param class-string<Throwable> $exception */
    #[DataProvider('invalidProviderResults')]
    public function testRejectsForeignProviderDataAndSanitizesProviderFailures(string $scenario, string $exception): void
    {
        $topUp = PrepaidTopUpFixture::create();
        $client = PaymentCardFixture::mock(ClientInterface::class);
        $method = ['id' => 'pm_test123', 'object' => 'payment_method', 'customer' => $scenario === 'foreign_card' ? 'cus_foreign' : ($scenario === 'detached_card' ? null : 'cus_test123'), 'type' => $scenario === 'wrong_type' ? 'other' : 'card'];
        $client->shouldReceive('request')->once()->ordered()->withArgs(static fn (string $method, string $url): bool => $method === 'get' && str_ends_with($url, '/payment_methods/pm_test123'))
            ->andReturn([json_encode($method, JSON_THROW_ON_ERROR), 200, []]);
        if (! in_array($scenario, ['foreign_card', 'detached_card', 'wrong_type'], true)) {
            $intent = ['id' => $scenario === 'intent_id' ? 'invalid' : 'pi_test123', 'object' => 'payment_intent', 'amount' => $scenario === 'amount' ? 1001 : 1000, 'currency' => $scenario === 'currency' ? 'jpy' : 'usd', 'customer' => $scenario === 'foreign_intent' ? 'cus_foreign' : 'cus_test123', 'payment_method' => $scenario === 'intent_card' ? 'pm_foreign' : 'pm_test123', 'status' => $scenario === 'status' ? 'requires_capture' : 'requires_action', 'client_secret' => $scenario === 'secret' ? null : ($scenario === 'empty_secret' ? '' : 'sensitive_secret'), 'metadata' => ['prepaid_top_up_id' => $scenario === 'metadata' ? 'foreign' : (string) $topUp->topUpIdentifier()]];
            $expectation = $client->shouldReceive('request')->once()->ordered()->withArgs(static fn (string $method, string $url): bool => $method === 'post' && str_ends_with($url, '/payment_intents'));
            if ($scenario === 'connection') {
                $expectation->andThrow(new ApiConnectionException('sensitive_secret'));
            } else {
                $expectation->andReturn([$scenario === 'malformed' ? 'sensitive_secret invalid json' : json_encode($intent, JSON_THROW_ON_ERROR), 200, []]);
            }
        }
        $old = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($client);

        try {
            (new PrepaidTopUpGateway(new StripeClient('test_key')))->startOrResume($topUp);
            self::fail('Expected invalid provider result to be rejected');
        } catch (PrepaidTopUpGatewayException|InvalidPaymentMethodException $e) {
            self::assertInstanceOf($exception, $e);
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString('sensitive_secret', (string) $e);
        } finally {
            ApiRequestor::setHttpClient($old);
        }
    }

    public function testUnknownOldRequestNeverCreatesAnotherPaymentAfterProviderKeyExpiry(): void
    {
        $client = PaymentCardFixture::mock(ClientInterface::class);
        $client->shouldNotReceive('request');
        $old = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($client);

        try {
            $this->expectException(PrepaidTopUpGatewayException::class);
            (new PrepaidTopUpGateway(new StripeClient('test_key')))->startOrResume(PrepaidTopUpFixture::create(createdAt: new DateTimeImmutable('-24 hours')));
        } finally {
            ApiRequestor::setHttpClient($old);
        }
    }

    public function testResumeRetrievesSameIntentInsteadOfCreatingOrConfirmingAgain(): void
    {
        $topUp = PrepaidTopUpFixture::create(new StripePaymentIntentId('pi_test123'), new DateTimeImmutable('-2 days'));
        $client = PaymentCardFixture::mock(ClientInterface::class);
        $client->shouldReceive('request')->once()->ordered()->withArgs(static fn (string $method, string $url): bool => $method === 'get' && str_ends_with($url, '/payment_methods/pm_test123'))
            ->andReturn(['{"id":"pm_test123","object":"payment_method","customer":"cus_test123","type":"card"}', 200, []]);
        $client->shouldReceive('request')->once()->ordered()->withArgs(static fn (string $method, string $url): bool => $method === 'get' && str_ends_with($url, '/payment_intents/pi_test123'))
            ->andReturn([json_encode(['id' => 'pi_test123', 'object' => 'payment_intent', 'amount' => 1000, 'currency' => 'usd', 'customer' => 'cus_test123', 'payment_method' => 'pm_test123', 'status' => 'succeeded', 'client_secret' => 'never_expose', 'metadata' => ['prepaid_top_up_id' => (string) $topUp->topUpIdentifier()]], JSON_THROW_ON_ERROR), 200, []]);
        $old = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($client);

        try {
            $result = (new PrepaidTopUpGateway(new StripeClient('test_key')))->startOrResume($topUp);
            self::assertSame(TopUpPaymentStatus::PENDING, $result->status);
            self::assertNull($result->clientSecret);
        } finally {
            ApiRequestor::setHttpClient($old);
        }
    }
}
