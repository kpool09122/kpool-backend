<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query;

readonly class AdvertisementDetailReadModel
{
    public function __construct(
        public string $advertisementIdentifier,
        public string $wikiIdentifier,
        public ?string $wikiName,
        public string $imageIdentifier,
        public string $imageUrl,
        public string $mobileImageIdentifier,
        public string $mobileImageUrl,
        public string $destinationUrl,
        public int $cpc,
        public int $budget,
        public string $startsAt,
        public string $endsAt,
        public bool $autoRenew,
        public string $status,
    ) {
    }

    /** @return array{advertisementIdentifier:string,wikiIdentifier:string,wikiName:?string,imageIdentifier:string,imageUrl:string,mobileImageIdentifier:string,mobileImageUrl:string,destinationUrl:string,cpc:int,budget:int,startsAt:string,endsAt:string,autoRenew:bool,status:string} */
    public function toArray(): array
    {
        return [
            'advertisementIdentifier' => $this->advertisementIdentifier,
            'wikiIdentifier' => $this->wikiIdentifier,
            'wikiName' => $this->wikiName,
            'imageIdentifier' => $this->imageIdentifier,
            'imageUrl' => $this->imageUrl,
            'mobileImageIdentifier' => $this->mobileImageIdentifier,
            'mobileImageUrl' => $this->mobileImageUrl,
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
