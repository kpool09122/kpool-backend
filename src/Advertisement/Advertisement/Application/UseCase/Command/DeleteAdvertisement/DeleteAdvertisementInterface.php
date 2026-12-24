<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement;

use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementDeletionUnavailableException;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface DeleteAdvertisementInterface
{
    /**
     * Caller must manage the transaction covering advertisement record deletion.
     * @throws UnauthorizedException
     * @throws AdvertisementDeletionUnavailableException
     * @throws AdvertisementNotFoundException
     */
    public function process(DeleteAdvertisementInputPort $input): void;
}
