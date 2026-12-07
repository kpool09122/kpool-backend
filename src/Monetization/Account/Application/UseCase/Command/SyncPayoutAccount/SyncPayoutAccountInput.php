<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount;

use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

readonly class SyncPayoutAccountInput implements SyncPayoutAccountInputPort
{
    public function __construct(private ConnectedAccountId $connectedAccountId)
    {
    }

    public function connectedAccountId(): ConnectedAccountId
    {
        return $this->connectedAccountId;
    }
}
