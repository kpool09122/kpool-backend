<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command;

use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\Capability;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;

readonly class SyncReceivePayoutCapability
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private ConnectGatewayInterface $connectGateway,
    ) {
    }

    public function process(ConnectedAccountId $connectedAccountId): void
    {
        $account = $this->monetizationAccountRepository->findByConnectedAccountIdForUpdate($connectedAccountId);
        if ($account === null) {
            return;
        }

        $ready = $this->connectGateway->getAccountStatus($connectedAccountId)->canReceivePayouts();
        if ($ready === $account->canReceivePayout()) {
            return;
        }

        if ($ready) {
            $account->grantCapability(Capability::RECEIVE_PAYOUT);
        } else {
            $account->revokeCapability(Capability::RECEIVE_PAYOUT);
        }
        $this->monetizationAccountRepository->save($account);
    }
}
