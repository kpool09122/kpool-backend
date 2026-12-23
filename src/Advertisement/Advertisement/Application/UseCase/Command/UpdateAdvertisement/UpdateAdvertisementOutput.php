<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use LogicException;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;

class UpdateAdvertisementOutput implements UpdateAdvertisementOutputPort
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

    /** @return array{advertisementIdentifier:string,wikiIdentifier:string,imageIdentifier:string,mobileImageIdentifier:string,destinationUrl:string,cpc:int,budget:int,startsAt:string,endsAt:string,autoRenew:bool,status:string} */
    public function toArray(): array
    {
        $advertisement = $this->advertisement ?? throw new LogicException('Advertisement has not been updated.');
        $creative = $advertisement->creative();
        $terms = $advertisement->terms();
        $period = $terms->period();

        return [
            'advertisementIdentifier' => (string) $advertisement->advertisementIdentifier(),
            'wikiIdentifier' => (string) $advertisement->wikiIdentifier(),
            'imageIdentifier' => (string) $creative->imageIdentifier(),
            'mobileImageIdentifier' => (string) $creative->mobileImageIdentifier(),
            'destinationUrl' => (string) $creative->destinationUrl(),
            'cpc' => $terms->cpc()->amount(),
            'budget' => $terms->budget()->amount(),
            'startsAt' => $period->startsAt()->format(DATE_ATOM),
            'endsAt' => $period->endsAt()->format(DATE_ATOM),
            'autoRenew' => $terms->autoRenew(),
            'status' => $advertisement->status()->value,
        ];
    }
}
