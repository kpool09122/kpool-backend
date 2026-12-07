<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount;

use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;

interface SyncPayoutAccountInterface
{
    /**
     * @throws PayoutAccountSynchronizationException
     */
    public function process(SyncPayoutAccountInputPort $input): void;
}
