<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement;

use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementDetailReadModel;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface GetAdvertisementInterface
{
    /** @throws UnauthorizedException
     * @throws AdvertisementNotFoundException */
    public function process(GetAdvertisementInputPort $input): AdvertisementDetailReadModel;
}
