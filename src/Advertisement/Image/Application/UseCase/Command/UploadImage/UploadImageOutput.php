<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\UploadImage;

use LogicException;
use Source\Advertisement\Image\Domain\Entity\Image;

class UploadImageOutput implements UploadImageOutputPort
{
    private ?Image $image = null;

    public function setImage(Image $image): void
    {
        $this->image = $image;
    }

    public function image(): ?Image
    {
        return $this->image;
    }

    /** @return array{imageIdentifier:string,imageUrl:string,uploadedAt:string} */
    public function toArray(): array
    {
        $image = $this->image ?? throw new LogicException('Image has not been uploaded.');

        return ['imageIdentifier' => (string) $image->imageIdentifier(), 'imageUrl' => '/api/v1/advertisement/images/' . $image->imageIdentifier(), 'uploadedAt' => $image->uploadedAt()->format(DATE_ATOM)];
    }
}
