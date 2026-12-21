<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\UploadImage;

use Source\Advertisement\Image\Domain\Entity\Image;

interface UploadImageOutputPort
{
    public function setImage(Image $image): void;
}
