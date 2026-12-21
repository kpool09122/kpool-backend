<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\UploadImage;

use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Application\Exception\InvalidBase64ImageException;

interface UploadImageInterface
{
    /** @throws UnauthorizedException
     * @throws InvalidBase64ImageException */
    public function process(UploadImageInputPort $input, UploadImageOutputPort $output): void;
}
