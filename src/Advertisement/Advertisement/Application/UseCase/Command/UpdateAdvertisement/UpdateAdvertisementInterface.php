<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface UpdateAdvertisementInterface
{
    /**
     * @throws UnauthorizedException
     * @throws AdvertisementNotFoundException
     * @throws AdvertisementUpdateUnavailableException
     * @throws InvalidAdvertisementInputException
     * @throws ImageNotFoundException
     */
    public function process(UpdateAdvertisementInputPort $input, UpdateAdvertisementOutputPort $output): void;
}
