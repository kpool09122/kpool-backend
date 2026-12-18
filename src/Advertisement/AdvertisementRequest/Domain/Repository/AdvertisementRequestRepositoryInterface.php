<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Domain\Repository;

use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;

interface AdvertisementRequestRepositoryInterface
{
    public function findById(AdvertisementRequestIdentifier $identifier): ?AdvertisementRequest;

    public function save(AdvertisementRequest $advertisementRequest): void;

    /** @return AdvertisementRequest[] */
    public function findByAdvertisement(AdvertisementIdentifier $advertisementIdentifier): array;
}
