<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;

interface UpdateAdvertisementOutputPort
{
    public function setAdvertisement(Advertisement $advertisement): void;
}
