<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;

class CreativeTest extends TestCase
{
    public function testPreservesFixedImageReferenceAndDestination(): void
    {
        $image = new ImageIdentifier('69200000-0000-7000-8000-000000000099');
        $url = new DestinationUrl('https://example.com');
        $creative = new Creative($image, $url);
        self::assertSame($image, $creative->imageIdentifier());
        self::assertSame($url, $creative->destinationUrl());
    }
}
