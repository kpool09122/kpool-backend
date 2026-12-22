<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Infrastructure\Factory;

use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Factory\AdvertisementFactoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class AdvertisementFactory implements AdvertisementFactoryInterface
{
    public function __construct(private UuidGeneratorInterface $uuidGenerator)
    {
    }

    public function create(AccountIdentifier $accountIdentifier, WikiIdentifier $wikiIdentifier, Creative $creative, AdvertisementTerms $terms): Advertisement
    {
        return new Advertisement(
            new AdvertisementIdentifier($this->uuidGenerator->generate()),
            $accountIdentifier,
            $wikiIdentifier,
            $creative,
            $terms,
            AdvertisementStatus::UNPUBLISHED,
        );
    }
}
