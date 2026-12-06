<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability;

use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

readonly class SyncReceivePayoutCapabilityInput implements SyncReceivePayoutCapabilityInputPort
{
    public function __construct(private ConnectedAccountId $connectedAccountId)
    {
    }

    public function connectedAccountId(): ConnectedAccountId
    {
        return $this->connectedAccountId;
    }
}
