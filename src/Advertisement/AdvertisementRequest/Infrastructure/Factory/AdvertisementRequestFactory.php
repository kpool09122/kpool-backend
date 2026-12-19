<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Infrastructure\Factory;

use DateTimeImmutable;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\Factory\AdvertisementRequestFactoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class AdvertisementRequestFactory implements AdvertisementRequestFactoryInterface
{
    public function __construct(private UuidGeneratorInterface $uuidGenerator)
    {
    }

    public function create(AccountIdentifier $accountIdentifier, PrincipalIdentifier $applicantIdentifier, WikiIdentifier $wikiIdentifier, Creative $creative, AdvertisementTerms $terms, DateTimeImmutable $requestedAt, ?AdvertisementIdentifier $advertisementIdentifier = null): AdvertisementRequest
    {
        return new AdvertisementRequest(new AdvertisementRequestIdentifier($this->uuidGenerator->generate()), $accountIdentifier, $applicantIdentifier, $wikiIdentifier, $creative, $terms, $requestedAt, $advertisementIdentifier, AdvertisementRequestStatus::PENDING, null, null, null);
    }
}
