<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Query\ImagePageReadModel;
use Source\Advertisement\Image\Application\UseCase\Query\ImageReadModel;

class ImagePageReadModelTest extends TestCase
{
    public function testReturnsOnlyImagesAndNextCursor(): void
    {
        $image = new ImageReadModel('id', '2026-01-01T00:00:00+00:00');
        $page = new ImagePageReadModel([$image], 'next-cursor');
        self::assertSame(['images' => [$image->toArray()], 'nextCursor' => 'next-cursor'], $page->toArray());
    }

    public function testEmptyPageHasNoNextCursor(): void
    {
        $page = new ImagePageReadModel([], null);
        self::assertSame(['images' => [], 'nextCursor' => null], $page->toArray());
    }
}
