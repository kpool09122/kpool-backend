<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

class GetBankAccountsOutput implements GetBankAccountsOutputPort
{
    private bool $canReceivePayout = false;

    /** @var list<BankAccountReadModel> */
    private array $bankAccounts = [];

    /** @param list<BankAccountReadModel> $bankAccounts */
    public function output(bool $canReceivePayout, array $bankAccounts): void
    {
        $this->canReceivePayout = $canReceivePayout;
        $this->bankAccounts = $bankAccounts;
    }

    public function toArray(): array
    {
        return [
            'canReceivePayout' => $this->canReceivePayout,
            'bankAccounts' => array_map(static fn (BankAccountReadModel $bank): array => $bank->toArray(), $this->bankAccounts),
        ];
    }
}
