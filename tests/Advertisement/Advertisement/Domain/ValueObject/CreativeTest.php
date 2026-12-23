<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;

class CreativeTest extends TestCase
{
    public function testPreservesBothImageReferencesAndDestination(): void
    {
        $image = new ImageIdentifier('69200000-0000-7000-8000-000000000099');
        $url = new DestinationUrl('https://example.com');
        $mobileImage = new ImageIdentifier('69200000-0000-7000-8000-000000000098');
        $creative = new Creative($image, $url, $mobileImage);
        self::assertSame($image, $creative->imageIdentifier());
        self::assertSame($mobileImage, $creative->mobileImageIdentifier());
        self::assertSame($url, $creative->destinationUrl());
    }
}
