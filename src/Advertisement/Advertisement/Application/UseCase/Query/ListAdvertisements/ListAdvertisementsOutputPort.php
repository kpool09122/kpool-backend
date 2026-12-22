<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementReadModel;

interface ListAdvertisementsOutputPort
{
    /** @param list<AdvertisementReadModel> $advertisements */
    public function output(array $advertisements, ?string $nextCursor): void;
}
