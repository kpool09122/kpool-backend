<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use InvalidArgumentException;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface ListAdvertisementsInterface
{
    /**
     * @throws UnauthorizedException
     * @throws InvalidArgumentException
     */
    public function process(ListAdvertisementsInputPort $input, ListAdvertisementsOutputPort $output): void;
}
