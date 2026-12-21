<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query;

readonly class ImageContentReadModel
{
    public function __construct(public string $bytes)
    {
    }
}
