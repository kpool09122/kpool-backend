<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query\ListImages;

use InvalidArgumentException;
use Source\Advertisement\Image\Application\UseCase\Query\ImagePageReadModel;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface ListImagesInterface
{
    /**
     * @throws UnauthorizedException
     * @throws InvalidArgumentException
     */
    public function process(ListImagesInputPort $input): ImagePageReadModel;
}
