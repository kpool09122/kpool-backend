<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;

readonly class Creative
{
    public function __construct(
        private ImageIdentifier $imageIdentifier,
        private DestinationUrl $destinationUrl,
    ) {
    }

    public function imageIdentifier(): ImageIdentifier
    {
        return $this->imageIdentifier;
    }

    public function destinationUrl(): DestinationUrl
    {
        return $this->destinationUrl;
    }
}
