<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Infrastructure\Factory;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Analyze\Wiki\Infrastructure\Factory\WikiDailyTrafficReportFactory;
use Source\Shared\Infrastructure\Service\Uuid\UuidGenerator;

class WikiDailyTrafficReportFactoryTest extends TestCase
{
    public function testCreatesANewIdentityForEachDirection(): void
    {
        $factory = new WikiDailyTrafficReportFactory(new UuidGenerator());
        $day = new UtcDate('2020-01-01');
        $outbound = $factory->create($day, WikiTrafficDirection::Outbound);
        $inbound = $factory->create($day, WikiTrafficDirection::Inbound);

        self::assertNotEquals($outbound->identifier, $inbound->identifier);
        self::assertSame($day, $inbound->day);
        self::assertSame(WikiTrafficDirection::Inbound, $inbound->direction);
        self::assertFalse($inbound->isMeasured());
    }
}
