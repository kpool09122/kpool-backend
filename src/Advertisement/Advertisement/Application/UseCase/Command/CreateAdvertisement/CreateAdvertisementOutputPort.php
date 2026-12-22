<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;

interface CreateAdvertisementOutputPort
{
    public function setAdvertisement(Advertisement $advertisement): void;
}
