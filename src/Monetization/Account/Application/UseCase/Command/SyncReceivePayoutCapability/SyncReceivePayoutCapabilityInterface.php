<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability;

interface SyncReceivePayoutCapabilityInterface
{
    public function process(SyncReceivePayoutCapabilityInputPort $input): void;
}
