<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

class GetBankAccountsOutput implements GetBankAccountsOutputPort
{
    private bool $canReceivePayout = false;

    /** @var list<BankAccountReadModel> */
    private array $bankAccounts = [];

    /** @var list<string>|null */
    private ?array $onboardingCountryCodes = null;

    /**
     * @param list<BankAccountReadModel> $bankAccounts
     * @param list<string>|null $onboardingCountryCodes
     */
    public function output(bool $canReceivePayout, array $bankAccounts, ?array $onboardingCountryCodes = null): void
    {
        $this->canReceivePayout = $canReceivePayout;
        $this->bankAccounts = $bankAccounts;
        $this->onboardingCountryCodes = $onboardingCountryCodes;
    }

    public function toArray(): array
    {
        return [
            'canReceivePayout' => $this->canReceivePayout,
            'bankAccounts' => array_map(static fn (BankAccountReadModel $bank): array => $bank->toArray(), $this->bankAccounts),
            ...($this->onboardingCountryCodes === null ? [] : ['onboardingCountryCodes' => $this->onboardingCountryCodes]),
        ];
    }
}
