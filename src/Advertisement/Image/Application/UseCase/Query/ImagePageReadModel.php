<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query;

readonly class ImagePageReadModel
{
    /** @param list<ImageReadModel> $images */
    public function __construct(
        private array $images,
        private ?string $nextCursor,
    ) {
    }

    /** @return array{images:list<array{imageIdentifier:string,imageUrl:string,uploadedAt:string}>,nextCursor:?string} */
    public function toArray(): array
    {
        return [
            'images' => array_map(static fn (ImageReadModel $image): array => $image->toArray(), $this->images),
            'nextCursor' => $this->nextCursor,
        ];
    }
}
