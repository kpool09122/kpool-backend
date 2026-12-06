<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInput;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

class SyncReceivePayoutCapabilityInputTest extends TestCase
{
    public function testPreservesConnectedAccountId(): void
    {
        $connectedAccountId = new ConnectedAccountId('acct_test123456');
        $input = new SyncReceivePayoutCapabilityInput($connectedAccountId);

        self::assertSame($connectedAccountId, $input->connectedAccountId());
    }
}
