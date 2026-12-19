<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Query\ImagePageReadModel;

class ImagePageReadModelTest extends TestCase
{
    public function testContract(): void
    {
        $page = new ImagePageReadModel([], 1, 1, 0, 20);
        self::assertSame(['images' => [], 'pagination' => ['currentPage' => 1, 'lastPage' => 1, 'total' => 0, 'perPage' => 20]], $page->toArray());
    }
}
