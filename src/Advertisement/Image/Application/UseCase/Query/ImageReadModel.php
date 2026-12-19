<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query;

readonly class ImageReadModel
{
    public function __construct(public string $imageIdentifier, public string $uploadedAt)
    {
    }

    /** @return array{imageIdentifier:string,imageUrl:string,uploadedAt:string} */
    public function toArray(): array
    {
        return ['imageIdentifier' => $this->imageIdentifier, 'imageUrl' => '/api/v1/advertisement/images/' . $this->imageIdentifier, 'uploadedAt' => $this->uploadedAt];
    }
}
