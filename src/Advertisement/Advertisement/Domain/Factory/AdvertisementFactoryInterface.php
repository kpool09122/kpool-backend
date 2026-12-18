<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Factory;

use DomainException;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;

interface AdvertisementFactoryInterface
{
    /**
     * Create a fresh identifier and an advertisement from an approved new request.
     *
     * @throws DomainException
     */
    public function create(AdvertisementRequest $approvedRequest): Advertisement;
}
