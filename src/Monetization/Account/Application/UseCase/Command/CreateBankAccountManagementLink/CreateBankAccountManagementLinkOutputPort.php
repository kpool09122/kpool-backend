<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

interface CreateBankAccountManagementLinkOutputPort
{
    public function setManagementUrl(string $managementUrl): void;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
