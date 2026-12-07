<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Domain\Exception;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;

class PayoutAccountSynchronizationExceptionTest extends TestCase
{
    public function testPreservesAnExplicitCauseAndUsesCodeZero(): void
    {
        $previous = new RuntimeException('cause');
        $exception = new PayoutAccountSynchronizationException($previous);
        self::assertSame($previous, $exception->getPrevious());
        self::assertSame(0, $exception->getCode());
        self::assertSame('Unable to synchronize payout accounts.', $exception->getMessage());
        self::assertNull((new PayoutAccountSynchronizationException())->getPrevious());
    }
}
