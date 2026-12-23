<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface UpdateAdvertisementInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function principalIdentifier(): PrincipalIdentifier;

    public function advertisementIdentifier(): AdvertisementIdentifier;

    public function creative(): Creative;

    public function terms(): AdvertisementTerms;
}
