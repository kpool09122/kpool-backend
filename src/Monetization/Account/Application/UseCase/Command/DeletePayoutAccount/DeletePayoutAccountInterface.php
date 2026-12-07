<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount;

use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;

interface DeletePayoutAccountInterface
{
    /** @throws PayoutAccountSynchronizationException */
    public function process(DeletePayoutAccountInputPort $input): void;
}
