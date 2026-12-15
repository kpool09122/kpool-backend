<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\ValueObject\TrafficBucket;

class TrafficBucketTest extends TestCase
{
    public function testAllCategoriesAcceptUnknownDetails(): void
    {
        foreach (TrafficBucket::CATEGORIES as $category) {
            self::assertSame($category, (new TrafficBucket($category))->category);
        }
    }

    public function testUnregisteredClassificationIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TrafficBucket('guessed_ai');
    }
}
