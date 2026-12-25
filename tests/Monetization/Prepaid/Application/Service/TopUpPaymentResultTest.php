<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Application\Service;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Application\Service\TopUpPaymentResult;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;

class TopUpPaymentResultTest extends TestCase
{
    public function testPreservesProviderObservation(): void
    {
        $id = new StripePaymentIntentId('pi_test123');
        $result = new TopUpPaymentResult($id, TopUpPaymentStatus::REQUIRES_ACTION, 'test_secret');
        self::assertSame($id, $result->paymentIntentId);
        self::assertSame(TopUpPaymentStatus::REQUIRES_ACTION, $result->status);
        self::assertSame('test_secret', $result->clientSecret);
    }
}
