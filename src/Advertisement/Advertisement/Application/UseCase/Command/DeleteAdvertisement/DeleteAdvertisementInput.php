<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement;

use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

readonly class DeleteAdvertisementInput implements DeleteAdvertisementInputPort
{
    public function __construct(private AccountIdentifier $accountIdentifier, private PrincipalIdentifier $principalIdentifier, private AdvertisementIdentifier $advertisementIdentifier)
    {
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function principalIdentifier(): PrincipalIdentifier
    {
        return $this->principalIdentifier;
    }

    public function advertisementIdentifier(): AdvertisementIdentifier
    {
        return $this->advertisementIdentifier;
    }
}
