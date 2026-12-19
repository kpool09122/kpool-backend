<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Command\UploadImage;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageOutput;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Tests\Helper\StrTestHelper;

class UploadImageOutputTest extends TestCase
{
    public function testSerialization(): void
    {
        $id = StrTestHelper::generateUuid();
        $image = new Image(new ImageIdentifier($id), new AccountIdentifier(StrTestHelper::generateUuid()), new ImagePath('images/test.webp'), new PrincipalIdentifier(StrTestHelper::generateUuid()), new DateTimeImmutable('2026-01-01T00:00:00Z'));
        $output = new UploadImageOutput();
        self::assertNull($output->image());
        $output->setImage($image);
        self::assertSame($image, $output->image());
        self::assertSame(['imageIdentifier' => $id, 'previewUrl' => '/api/v1/advertisement/images/' . $id . '/preview', 'uploadedAt' => '2026-01-01T00:00:00+00:00'], $output->toArray());
    }

    public function testUninitializedOutputCannotBeSerialized(): void
    {
        $this->expectException(LogicException::class);
        (new UploadImageOutput())->toArray();
    }
}
