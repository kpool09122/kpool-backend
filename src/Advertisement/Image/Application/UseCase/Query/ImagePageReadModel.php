<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query;

readonly class ImagePageReadModel
{
    /** @param ImageReadModel[] $images */
    public function __construct(private array $images, private int $currentPage, private int $lastPage, private int $total, private int $perPage)
    {
    }

    /** @return array{images:array<array{imageIdentifier:string,previewUrl:string,uploadedAt:string}>,pagination:array{currentPage:int,lastPage:int,total:int,perPage:int}} */
    public function toArray(): array
    {
        return ['images' => array_map(static fn (ImageReadModel $image): array => $image->toArray(), $this->images), 'pagination' => ['currentPage' => $this->currentPage, 'lastPage' => $this->lastPage, 'total' => $this->total, 'perPage' => $this->perPage]];
    }
}
