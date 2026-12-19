<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Query\ImageContentReadModel;

class ImageContentReadModelTest extends TestCase
{
    public function testContract(): void
    {
        $bytes = "RIFF\0WEBP";
        self::assertSame($bytes, (new ImageContentReadModel($bytes))->bytes);
    }
}
