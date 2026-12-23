<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

readonly class UpdateAdvertisementInput implements UpdateAdvertisementInputPort
{
    public function __construct(
        private AccountIdentifier $accountIdentifier,
        private PrincipalIdentifier $principalIdentifier,
        private AdvertisementIdentifier $advertisementIdentifier,
        private Creative $creative,
        private AdvertisementTerms $terms,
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

    public function advertisementIdentifier(): AdvertisementIdentifier
    {
        return $this->advertisementIdentifier;
    }

    public function creative(): Creative
    {
        return $this->creative;
    }

    public function terms(): AdvertisementTerms
    {
        return $this->terms;
    }
}
