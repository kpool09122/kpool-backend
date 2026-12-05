<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\ProvisionMonetizationAccount;

use Source\Monetization\Account\Application\Exception\MonetizationAccountAlreadyExistsException;
use Source\Monetization\Account\Domain\Factory\MonetizationAccountFactoryInterface;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

readonly class ProvisionMonetizationAccount implements ProvisionMonetizationAccountInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private MonetizationAccountFactoryInterface $factory,
    ) {
    }

    public function ensureExists(AccountIdentifier $accountIdentifier): void
    {
        if ($this->monetizationAccountRepository->findByAccountIdentifier($accountIdentifier) === null) {
            $this->monetizationAccountRepository->createIfMissing($this->factory->create($accountIdentifier));
        }
    }

    /**
     * @param ProvisionMonetizationAccountInputPort $input
     * @param ProvisionMonetizationAccountOutputPort $output
     * @return void
     * @throws MonetizationAccountAlreadyExistsException
     */
    public function process(ProvisionMonetizationAccountInputPort $input, ProvisionMonetizationAccountOutputPort $output): void
    {
        $existing = $this->monetizationAccountRepository->findByAccountIdentifier($input->accountIdentifier());

        if ($existing !== null) {
            throw new MonetizationAccountAlreadyExistsException();
        }

        $account = $this->factory->create($input->accountIdentifier());
        if (! $this->monetizationAccountRepository->createIfMissing($account)) {
            throw new MonetizationAccountAlreadyExistsException();
        }

        $output->setMonetizationAccount($account);
    }
}
