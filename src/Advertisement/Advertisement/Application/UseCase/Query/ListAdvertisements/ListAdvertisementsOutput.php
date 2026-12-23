<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementReadModel;

class ListAdvertisementsOutput implements ListAdvertisementsOutputPort
{
    /** @var list<AdvertisementReadModel> */
    private array $advertisements = [];

    private ?string $nextCursor = null;

    /** @param list<AdvertisementReadModel> $advertisements */
    public function output(array $advertisements, ?string $nextCursor): void
    {
        $this->advertisements = $advertisements;
        $this->nextCursor = $nextCursor;
    }

    /** @return array{advertisements:list<array{advertisementIdentifier:string,wikiIdentifier:string,wikiName:?string,imageIdentifier:string,imageUrl:string,mobileImageIdentifier:string,mobileImageUrl:string,cpc:int,budget:int,startsAt:string,endsAt:string,status:string}>,nextCursor:?string} */
    public function toArray(): array
    {
        return [
            'advertisements' => array_map(static fn (AdvertisementReadModel $advertisement): array => $advertisement->toArray(), $this->advertisements),
            'nextCursor' => $this->nextCursor,
        ];
    }
}
