<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Domain\Factory;

use DateTimeImmutable;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;

interface ImageFactoryInterface
{
    public function create(AccountIdentifier $accountIdentifier, ImagePath $imagePath, PrincipalIdentifier $uploaderIdentifier, DateTimeImmutable $uploadedAt): Image;
}
