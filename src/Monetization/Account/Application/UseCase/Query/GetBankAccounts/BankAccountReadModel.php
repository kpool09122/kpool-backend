<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

readonly class BankAccountReadModel
{
    public function __construct(
        private string $payoutAccountIdentifier,
        private ?string $bankName,
        private ?string $last4,
        private ?string $currency,
        private bool $isDefault,
    ) {
    }

    /** @return array{payoutAccountIdentifier: string, bankName: ?string, last4: ?string, currency: ?string, isDefault: bool} */
    public function toArray(): array
    {
        return [
            'payoutAccountIdentifier' => $this->payoutAccountIdentifier,
            'bankName' => $this->bankName,
            'last4' => $this->last4,
            'currency' => $this->currency,
            'isDefault' => $this->isDefault,
        ];
    }
}
