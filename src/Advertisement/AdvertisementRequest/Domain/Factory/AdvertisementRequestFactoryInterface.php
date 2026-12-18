<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Domain\Factory;

use DateTimeImmutable;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

interface AdvertisementRequestFactoryInterface
{
    public function create(
        AccountIdentifier $accountIdentifier,
        PrincipalIdentifier $applicantIdentifier,
        WikiIdentifier $wikiIdentifier,
        Creative $creative,
        AdvertisementTerms $terms,
        DateTimeImmutable $requestedAt,
        ?AdvertisementIdentifier $advertisementIdentifier = null,
    ): AdvertisementRequest;
}
