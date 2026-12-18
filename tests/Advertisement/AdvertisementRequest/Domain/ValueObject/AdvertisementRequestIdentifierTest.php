<?php

declare(strict_types=1);

namespace Tests\Advertisement\AdvertisementRequest\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;

class AdvertisementRequestIdentifierTest extends TestCase
{
    public function testRoundTrips(): void
    {
        self::assertSame('69200000-0000-7000-8000-000000000099', (string) new AdvertisementRequestIdentifier('69200000-0000-7000-8000-000000000099'));
    }

    public function testRejectsInvalidIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdvertisementRequestIdentifier('invalid');
    }
}
