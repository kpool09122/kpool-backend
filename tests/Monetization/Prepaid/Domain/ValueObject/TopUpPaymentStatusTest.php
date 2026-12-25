<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;

class TopUpPaymentStatusTest extends TestCase
{
    public function testContract(): void
    {
        self::assertSame(['requires_action', 'pending', 'rejected'], array_map(static fn (TopUpPaymentStatus $status): string => $status->value, TopUpPaymentStatus::cases()));
    }
}
