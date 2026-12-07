<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount;

use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;
use Source\Monetization\Account\Domain\Factory\PayoutAccountFactoryInterface;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PayoutAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;

readonly class SyncPayoutAccount implements SyncPayoutAccountInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private PayoutAccountRepositoryInterface $payoutAccountRepository,
        private PayoutAccountFactoryInterface $payoutAccountFactory,
        private ConnectGatewayInterface $connectGateway,
    ) {
    }

    /** @throws PayoutAccountSynchronizationException */
    public function process(SyncPayoutAccountInputPort $input): void
    {
        $account = $this->monetizationAccountRepository->findByConnectedAccountId($input->connectedAccountId());
        if ($account === null) {
            return;
        }

        $current = $this->connectGateway->getPayoutAccounts($input->connectedAccountId());
        if ($current === []) {
            return;
        }

        $accountId = $account->monetizationAccountIdentifier();
        $existing = [];
        foreach ($this->payoutAccountRepository->findByMonetizationAccountId($accountId) as $payoutAccount) {
            $existing[(string) $payoutAccount->externalAccountId()] = $payoutAccount;
        }

        foreach ($current as $external) {
            $payoutAccount = $existing[(string) $external->externalAccountId]
                ?? $this->payoutAccountFactory->create($accountId, $external->externalAccountId);
            $payoutAccount->updateMeta($external->meta);
            if ($external->isDefault) {
                $payoutAccount->markAsDefault();
            } else {
                $payoutAccount->unmarkAsDefault();
            }
            $payoutAccount->activate();
            $this->payoutAccountRepository->save($payoutAccount);
        }
    }
}
