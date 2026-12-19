<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query;

readonly class ImageReadModel
{
    public function __construct(public string $imageIdentifier, public string $uploadedAt)
    {
    }

    /** @return array{imageIdentifier:string,previewUrl:string,uploadedAt:string} */
    public function toArray(): array
    {
        return ['imageIdentifier' => $this->imageIdentifier, 'previewUrl' => '/api/v1/advertisement/images/' . $this->imageIdentifier . '/preview', 'uploadedAt' => $this->uploadedAt];
    }
}
