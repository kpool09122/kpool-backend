<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;

class AdvertisementStatusTest extends TestCase
{
    public function testPersistedValues(): void
    {
        self::assertSame('unpublished', AdvertisementStatus::UNPUBLISHED->value);
        self::assertSame('active', AdvertisementStatus::ACTIVE->value);
        self::assertSame('stopped', AdvertisementStatus::STOPPED->value);
    }
}
