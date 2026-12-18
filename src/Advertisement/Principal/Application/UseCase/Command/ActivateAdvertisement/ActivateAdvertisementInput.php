<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;

readonly class ActivateAdvertisementInput implements ActivateAdvertisementInputPort
{
    public function __construct(
        private IdentityIdentifier $identityIdentifier,
        private AccountIdentifier $accountIdentifier,
    ) {
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function identityIdentifier(): IdentityIdentifier
    {
        return $this->identityIdentifier;
    }
}
