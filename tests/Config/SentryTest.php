<?php

declare(strict_types=1);

namespace Tests\Config;

use RuntimeException;
use Sentry\Event;
use Sentry\EventHint;
use Tests\TestCase;

class SentryTest extends TestCase
{
    public function testConnectWebhookRequestBodyAndSignatureAreRemovedBeforeReporting(): void
    {
        $this->app()->detectEnvironment(static fn (): string => 'production');
        config(['sentry.dsn' => 'https://public@example.test/1']);
        $event = Event::createEvent();
        $event->setRequest(['url' => 'https://api.example.test/webhook/stripe/connect/', 'method' => 'POST', 'data' => ['account_holder_name' => 'PRIVATE HOLDER', 'account_number' => '123456789'], 'headers' => ['Stripe-Signature' => 'secret']]);
        $configuration = require __DIR__ . '/../../config/sentry.php';
        self::assertIsArray($configuration);
        $callback = $configuration['before_send'];
        self::assertIsCallable($callback);
        self::assertSame($event, $callback($event, EventHint::fromArray(['exception' => new RuntimeException('safe error')])));
        self::assertSame(['url' => '/webhook/stripe/connect', 'method' => 'POST'], $event->getRequest());
    }

    public function testUnrelatedRequestsKeepTheirExistingReportingContext(): void
    {
        $this->app()->detectEnvironment(static fn (): string => 'production');
        config(['sentry.dsn' => 'https://public@example.test/1']);
        $event = Event::createEvent();
        $request = ['url' => 'https://api.example.test/api/v1/other', 'method' => 'GET'];
        $event->setRequest($request);
        $configuration = require __DIR__ . '/../../config/sentry.php';
        self::assertIsArray($configuration);
        $callback = $configuration['before_send'];
        self::assertIsCallable($callback);
        $callback($event, EventHint::fromArray(['exception' => new RuntimeException('safe error')]));
        self::assertSame($request, $event->getRequest());
    }
}
