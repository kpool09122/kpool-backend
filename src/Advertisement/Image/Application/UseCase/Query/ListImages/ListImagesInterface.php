<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query\ListImages;

use Source\Advertisement\Image\Application\UseCase\Query\ImagePageReadModel;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface ListImagesInterface
{
    /** @throws UnauthorizedException */
    public function process(ListImagesInputPort $input): ImagePageReadModel;
}
