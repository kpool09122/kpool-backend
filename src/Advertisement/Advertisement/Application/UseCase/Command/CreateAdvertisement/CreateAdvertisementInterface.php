<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use Source\Advertisement\Advertisement\Application\Exception\WikiNotFoundException;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface CreateAdvertisementInterface
{
    /**
     * @throws UnauthorizedException
     * @throws ImageNotFoundException
     * @throws WikiNotFoundException
     */
    public function process(CreateAdvertisementInputPort $input, CreateAdvertisementOutputPort $output): void;
}
