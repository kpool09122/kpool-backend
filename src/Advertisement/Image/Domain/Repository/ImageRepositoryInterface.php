<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Domain\Repository;

use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface ImageRepositoryInterface
{
    public function findById(ImageIdentifier $identifier): ?Image;

    public function save(Image $image): void;

    public function delete(Image $image): void;

    /** @return Image[] */
    public function findByAccount(AccountIdentifier $accountIdentifier): array;
}
