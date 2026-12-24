<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\DeleteImage;

use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Domain\Exception\ImageInUseException;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface DeleteImageInterface
{
    /**
     * Caller must manage the transaction covering image record deletion.
     * @throws UnauthorizedException
     * @throws ImageNotFoundException
     * @throws ImageInUseException
     */
    public function process(DeleteImageInputPort $input): void;
}
