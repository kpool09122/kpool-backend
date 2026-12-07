<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount\SyncPayoutAccountInput;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

class SyncPayoutAccountInputTest extends TestCase
{
    public function testPreservesConnectedAccountIdentity(): void
    {
        $id = new ConnectedAccountId('acct_test123');
        self::assertSame($id, (new SyncPayoutAccountInput($id))->connectedAccountId());
    }
}
