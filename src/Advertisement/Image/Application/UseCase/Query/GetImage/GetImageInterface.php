<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query\GetImage;

use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\UseCase\Query\ImageContentReadModel;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface GetImageInterface
{
    /** @throws UnauthorizedException
     * @throws ImageNotFoundException */
    public function process(GetImageInputPort $input): ImageContentReadModel;
}
