<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Infrastructure\Factory;

use DomainException;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Factory\AdvertisementFactoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class AdvertisementFactory implements AdvertisementFactoryInterface
{
    public function __construct(private UuidGeneratorInterface $uuidGenerator)
    {
    }

    public function createUnpublished(AccountIdentifier $accountIdentifier, WikiIdentifier $wikiIdentifier, Creative $creative, AdvertisementTerms $terms): Advertisement
    {
        return new Advertisement(new AdvertisementIdentifier($this->uuidGenerator->generate()), $accountIdentifier, $wikiIdentifier, $creative, $terms, AdvertisementStatus::UNPUBLISHED);
    }

    public function create(AdvertisementRequest $approvedRequest): Advertisement
    {
        if (! $approvedRequest->isNewAdvertisement() || $approvedRequest->status() !== AdvertisementRequestStatus::APPROVED) {
            throw new DomainException('An advertisement requires an approved new request.');
        }

        return new Advertisement(
            new AdvertisementIdentifier($this->uuidGenerator->generate()),
            $approvedRequest->accountIdentifier(),
            $approvedRequest->wikiIdentifier(),
            $approvedRequest->creative(),
            $approvedRequest->terms(),
            AdvertisementStatus::ACTIVE,
        );
    }
}
