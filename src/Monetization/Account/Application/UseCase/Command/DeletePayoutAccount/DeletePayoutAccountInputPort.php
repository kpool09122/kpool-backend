<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount;

use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;

interface DeletePayoutAccountInputPort
{
    public function connectedAccountId(): ConnectedAccountId;

    public function externalAccountId(): ExternalAccountId;
}
