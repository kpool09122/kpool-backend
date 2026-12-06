<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

class CreateBankAccountManagementLinkOutput implements CreateBankAccountManagementLinkOutputPort
{
    private ?string $managementUrl = null;

    public function setManagementUrl(string $managementUrl): void
    {
        $this->managementUrl = $managementUrl;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'managementUrl' => $this->managementUrl,
        ];
    }
}
