<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability;

use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\Capability;

readonly class SyncReceivePayoutCapability implements SyncReceivePayoutCapabilityInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private ConnectGatewayInterface $connectGateway,
    ) {
    }

    public function process(SyncReceivePayoutCapabilityInputPort $input): void
    {
        $connectedAccountId = $input->connectedAccountId();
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
