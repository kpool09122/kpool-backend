<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount;

use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PayoutAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\PayoutAccountStatus;

readonly class DeletePayoutAccount implements DeletePayoutAccountInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private PayoutAccountRepositoryInterface $payoutAccountRepository,
        private ConnectGatewayInterface $connectGateway,
    ) {
    }

    /** @throws PayoutAccountSynchronizationException */
    public function process(DeletePayoutAccountInputPort $input): void
    {
        $account = $this->monetizationAccountRepository->findByConnectedAccountId($input->connectedAccountId());
        if ($account === null) {
            return;
        }

        $deletedId = (string) $input->externalAccountId();
        $defaultByExternalId = [];
        foreach ($this->connectGateway->getPayoutAccounts($input->connectedAccountId()) as $external) {
            $defaultByExternalId[(string) $external->externalAccountId] = $external->isDefault;
        }

        if (isset($defaultByExternalId[$deletedId])) {
            return;
        }

        foreach ($this->payoutAccountRepository->findByMonetizationAccountId($account->monetizationAccountIdentifier()) as $payoutAccount) {
            $externalId = (string) $payoutAccount->externalAccountId();
            if ($externalId === $deletedId) {
                if ($payoutAccount->status() !== PayoutAccountStatus::INACTIVE || $payoutAccount->isDefault()) {
                    $payoutAccount->deactivate();
                    $payoutAccount->unmarkAsDefault();
                    $this->payoutAccountRepository->save($payoutAccount);
                }

                continue;
            }

            // Stripe can change the default when a bank is removed.
            $isDefault = $defaultByExternalId[$externalId] ?? null;
            if ($payoutAccount->status() !== PayoutAccountStatus::ACTIVE || $isDefault === null || $payoutAccount->isDefault() === $isDefault) {
                continue;
            }

            if ($isDefault) {
                $payoutAccount->markAsDefault();
            } else {
                $payoutAccount->unmarkAsDefault();
            }
            $this->payoutAccountRepository->save($payoutAccount);
        }
    }
}
