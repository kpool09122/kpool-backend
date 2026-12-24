<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Repository;

use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;

interface AdvertisementRepositoryInterface
{
    public function findById(AdvertisementIdentifier $identifier): ?Advertisement;

    public function save(Advertisement $advertisement): void;

    public function delete(Advertisement $advertisement): void;
}
