<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;

class ImageIdentifierTest extends TestCase
{
    public function testRoundTrips(): void
    {
        self::assertSame('69200000-0000-7000-8000-000000000099', (string) new ImageIdentifier('69200000-0000-7000-8000-000000000099'));
    }

    public function testRejectsInvalidIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ImageIdentifier('invalid');
    }
}
