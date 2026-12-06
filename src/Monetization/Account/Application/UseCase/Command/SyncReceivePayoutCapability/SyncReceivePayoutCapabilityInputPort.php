<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability;

use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

interface SyncReceivePayoutCapabilityInputPort
{
    public function connectedAccountId(): ConnectedAccountId;
}
