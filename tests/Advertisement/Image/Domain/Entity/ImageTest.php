<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Domain\Entity;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;

class ImageTest extends TestCase
{
    public function testPreservesOwnershipAndFixedFileMapping(): void
    {
        $id = new ImageIdentifier('69200000-0000-7000-8000-000000000001');
        $account = new AccountIdentifier('69200000-0000-7000-8000-000000000002');
        $path = new ImagePath('advertisement/original.png');
        $uploader = new PrincipalIdentifier('69200000-0000-7000-8000-000000000003');
        $time = new DateTimeImmutable('2026-01-01');
        $image = new Image($id, $account, $path, $uploader, $time);
        $replacement = new Image(new ImageIdentifier('69200000-0000-7000-8000-000000000004'), $account, new ImagePath('advertisement/replacement.png'), $uploader, $time);
        self::assertSame($id, $image->imageIdentifier());
        self::assertSame($account, $image->accountIdentifier());
        self::assertSame($path, $image->imagePath());
        self::assertSame($uploader, $image->uploaderIdentifier());
        self::assertSame($time, $image->uploadedAt());
        self::assertNotEquals($image->imageIdentifier(), $replacement->imageIdentifier());
        self::assertSame('advertisement/original.png', (string) $image->imagePath());
    }
}
