<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Factory;

use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

interface AdvertisementFactoryInterface
{
    public function create(AccountIdentifier $accountIdentifier, WikiIdentifier $wikiIdentifier, Creative $creative, AdvertisementTerms $terms): Advertisement;
}
