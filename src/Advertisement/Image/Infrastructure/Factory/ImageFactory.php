<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Infrastructure\Factory;

use DateTimeImmutable;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Factory\ImageFactoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;

readonly class ImageFactory implements ImageFactoryInterface
{
    public function __construct(private UuidGeneratorInterface $uuidGenerator)
    {
    }

    public function create(AccountIdentifier $accountIdentifier, ImagePath $imagePath, PrincipalIdentifier $uploaderIdentifier, DateTimeImmutable $uploadedAt): Image
    {
        return new Image(new ImageIdentifier($this->uuidGenerator->generate()), $accountIdentifier, $imagePath, $uploaderIdentifier, $uploadedAt);
    }
}
