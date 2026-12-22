<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class CreateAdvertisementInput implements CreateAdvertisementInputPort
{
    public function __construct(
        private AccountIdentifier $accountIdentifier,
        private PrincipalIdentifier $principalIdentifier,
        private WikiIdentifier $wikiIdentifier,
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

    public function wikiIdentifier(): WikiIdentifier
    {
        return $this->wikiIdentifier;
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
