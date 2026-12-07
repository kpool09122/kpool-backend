<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount\DeletePayoutAccountInput;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;

class DeletePayoutAccountInputTest extends TestCase
{
    public function testPreservesConnectedAccountAndExternalAccountIdentity(): void
    {
        $connectedAccountId = new ConnectedAccountId('acct_test123');
        $externalAccountId = new ExternalAccountId('ba_test123');
        $input = new DeletePayoutAccountInput($connectedAccountId, $externalAccountId);

        self::assertSame($connectedAccountId, $input->connectedAccountId());
        self::assertSame($externalAccountId, $input->externalAccountId());
    }
}
