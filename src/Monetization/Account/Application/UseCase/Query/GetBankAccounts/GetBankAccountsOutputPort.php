<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

interface GetBankAccountsOutputPort
{
    /** @param list<BankAccountReadModel> $bankAccounts */
    public function output(bool $canReceivePayout, array $bankAccounts): void;

    /** @return array{canReceivePayout: bool, bankAccounts: list<array{payoutAccountIdentifier: string, bankName: ?string, last4: ?string, currency: ?string, isDefault: bool}>} */
    public function toArray(): array;
}
