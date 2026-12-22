<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

readonly class ListAdvertisementsInput implements ListAdvertisementsInputPort
{
    public function __construct(
        private AccountIdentifier $accountIdentifier,
        private PrincipalIdentifier $principalIdentifier,
        private ?string $cursor = null,
        private ?int $perPage = null,
    ) {
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function principalIdentifier(): PrincipalIdentifier
    {
        return $this->principalIdentifier;
    }

    public function cursor(): ?string
    {
        return $this->cursor;
    }

    public function perPage(): int
    {
        return $this->perPage ?? 10;
    }
}
