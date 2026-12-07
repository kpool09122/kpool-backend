<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount;

use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

interface SyncPayoutAccountInputPort
{
    public function connectedAccountId(): ConnectedAccountId;
}
