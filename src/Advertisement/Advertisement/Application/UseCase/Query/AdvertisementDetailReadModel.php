<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query;

readonly class AdvertisementDetailReadModel
{
    public function __construct(
        public string $advertisementIdentifier,
        public string $wikiIdentifier,
        public string $imageIdentifier,
        public string $imageUrl,
        public string $destinationUrl,
        public int $cpc,
        public int $budget,
        public string $startsAt,
        public string $endsAt,
        public bool $autoRenew,
        public string $status,
    ) {
    }

    /** @return array{advertisementIdentifier:string,wikiIdentifier:string,imageIdentifier:string,imageUrl:string,destinationUrl:string,cpc:int,budget:int,startsAt:string,endsAt:string,autoRenew:bool,status:string} */
    public function toArray(): array
    {
        return [
            'advertisementIdentifier' => $this->advertisementIdentifier,
            'wikiIdentifier' => $this->wikiIdentifier,
            'imageIdentifier' => $this->imageIdentifier,
            'imageUrl' => $this->imageUrl,
            'destinationUrl' => $this->destinationUrl,
            'cpc' => $this->cpc,
            'budget' => $this->budget,
            'startsAt' => $this->startsAt,
            'endsAt' => $this->endsAt,
            'autoRenew' => $this->autoRenew,
            'status' => $this->status,
        ];
    }
}
