<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;

readonly class Creative
{
    public function __construct(
        private ImageIdentifier $imageIdentifier,
        private DestinationUrl $destinationUrl,
        private ImageIdentifier $mobileImageIdentifier,
    ) {
    }

    public function imageIdentifier(): ImageIdentifier
    {
        return $this->imageIdentifier;
    }

    public function mobileImageIdentifier(): ImageIdentifier
    {
        return $this->mobileImageIdentifier;
    }

    public function destinationUrl(): DestinationUrl
    {
        return $this->destinationUrl;
    }
}
