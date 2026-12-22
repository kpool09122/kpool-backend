<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use LogicException;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;

class CreateAdvertisementOutput implements CreateAdvertisementOutputPort
{
    private ?Advertisement $advertisement = null;

    public function setAdvertisement(Advertisement $advertisement): void
    {
        $this->advertisement = $advertisement;
    }

    public function advertisement(): ?Advertisement
    {
        return $this->advertisement;
    }

    /** @return array{advertisementIdentifier: string} */
    public function toArray(): array
    {
        $advertisement = $this->advertisement ?? throw new LogicException('Advertisement has not been created.');

        return ['advertisementIdentifier' => (string) $advertisement->advertisementIdentifier()];
    }
}
