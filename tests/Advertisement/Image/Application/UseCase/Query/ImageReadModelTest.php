<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Query\ImageReadModel;

class ImageReadModelTest extends TestCase
{
    public function testContract(): void
    {
        $image = new ImageReadModel('id', 'time');
        self::assertSame(['imageIdentifier' => 'id', 'previewUrl' => '/api/v1/advertisement/images/id/preview', 'uploadedAt' => 'time'], $image->toArray());
    }
}
