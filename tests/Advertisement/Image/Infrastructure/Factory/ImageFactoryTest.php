<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Factory;

use DateTimeImmutable;
use Source\Advertisement\Image\Domain\Factory\ImageFactoryInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class ImageFactoryTest extends TestCase
{
    public function testCreatesFreshIdentifiersAndPreservesValues(): void
    {
        $factory = $this->app()->make(ImageFactoryInterface::class);
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $path = new ImagePath('/advertisements/example.webp');
        $uploader = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $at = new DateTimeImmutable('2026-12-19T12:00:00+00:00');
        $first = $factory->create($account, $path, $uploader, $at);
        $second = $factory->create($account, $path, $uploader, $at);
        self::assertNotSame((string) $first->imageIdentifier(), (string) $second->imageIdentifier());
        self::assertSame($account, $first->accountIdentifier());
        self::assertSame($path, $first->imagePath());
        self::assertSame($uploader, $first->uploaderIdentifier());
        self::assertSame($at, $first->uploadedAt());
    }
}
