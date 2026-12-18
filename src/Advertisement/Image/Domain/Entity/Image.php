<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Domain\Entity;

use DateTimeImmutable;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;

readonly class Image
{
    public function __construct(
        private ImageIdentifier $imageIdentifier,
        private AccountIdentifier $accountIdentifier,
        private ImagePath $imagePath,
        private PrincipalIdentifier $uploaderIdentifier,
        private DateTimeImmutable $uploadedAt,
    ) {
    }

    public function imageIdentifier(): ImageIdentifier
    {
        return $this->imageIdentifier;
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function imagePath(): ImagePath
    {
        return $this->imagePath;
    }

    public function uploaderIdentifier(): PrincipalIdentifier
    {
        return $this->uploaderIdentifier;
    }

    public function uploadedAt(): DateTimeImmutable
    {
        return $this->uploadedAt;
    }
}
