<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Factory;

use DomainException;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

interface AdvertisementFactoryInterface
{
    public function createUnpublished(AccountIdentifier $accountIdentifier, WikiIdentifier $wikiIdentifier, Creative $creative, AdvertisementTerms $terms): Advertisement;

    /**
     * Create a fresh identifier and an advertisement from an approved new request.
     *
     * @throws DomainException
     */
    public function create(AdvertisementRequest $approvedRequest): Advertisement;
}
