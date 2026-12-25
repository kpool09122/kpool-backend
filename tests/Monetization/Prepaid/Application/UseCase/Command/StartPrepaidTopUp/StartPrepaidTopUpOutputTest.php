<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Application\Service\TopUpPaymentResult;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpOutput;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;
use Tests\Helper\PrepaidTopUpFixture;

class StartPrepaidTopUpOutputTest extends TestCase
{
    public function testEmptyAndExactResponseContractWithoutLeakingSecret(): void
    {
        $output = new StartPrepaidTopUpOutput();
        self::assertSame([], $output->toArray());
        self::assertNull($output->status());
        self::assertFalse($output->created());
        $topUp = PrepaidTopUpFixture::create();
        foreach (TopUpPaymentStatus::cases() as $status) {
            $output->setTopUp($topUp, new TopUpPaymentResult(new StripePaymentIntentId('pi_test123'), $status, 'sensitive_secret'), true);
            $expected = ['topUpIdentifier' => (string) $topUp->topUpIdentifier(), 'paymentIntentIdentifier' => 'pi_test123', 'accountSnapshotIdentifier' => (string) $topUp->snapshotIdentifier(), 'amount' => 1000, 'currency' => 'USD', 'status' => $status->value];
            if ($status === TopUpPaymentStatus::REQUIRES_ACTION) {
                $expected['clientSecret'] = 'sensitive_secret';
            }
            self::assertSame($expected, $output->toArray());
            self::assertSame($status, $output->status());
            self::assertTrue($output->created());
        }
    }
}
