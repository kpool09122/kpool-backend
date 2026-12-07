<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount;

use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;

readonly class DeletePayoutAccountInput implements DeletePayoutAccountInputPort
{
    public function __construct(
        private ConnectedAccountId $connectedAccountId,
        private ExternalAccountId $externalAccountId,
    ) {
    }

    public function connectedAccountId(): ConnectedAccountId
    {
        return $this->connectedAccountId;
    }

    public function externalAccountId(): ExternalAccountId
    {
        return $this->externalAccountId;
    }
}
