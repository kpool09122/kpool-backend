<?php

declare(strict_types=1);

namespace Tests\Advertisement\AdvertisementRequest\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;

class AdvertisementRequestStatusTest extends TestCase
{
    public function testPersistedValues(): void
    {
        self::assertSame(['pending', 'approved', 'rejected'], array_map(static fn (AdvertisementRequestStatus $status): string => $status->value, AdvertisementRequestStatus::cases()));
    }
}
