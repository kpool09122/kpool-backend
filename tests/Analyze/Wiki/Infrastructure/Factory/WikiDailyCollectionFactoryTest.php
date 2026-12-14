<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Infrastructure\Factory;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionStatus;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Source\Analyze\Wiki\Infrastructure\Factory\WikiDailyCollectionFactory;
use Source\Shared\Infrastructure\Service\Uuid\UuidGenerator;

class WikiDailyCollectionFactoryTest extends TestCase
{
    public function testCreatesANewIdentityForEachCollection(): void
    {
        $factory = new WikiDailyCollectionFactory(new UuidGenerator());
        $day = new UtcDate('2020-01-01');
        $summary = $factory->create($day, WikiDailyDataset::Summary);
        $inbound = $factory->create($day, WikiDailyDataset::Inbound);

        self::assertNotEquals($summary->identifier, $inbound->identifier);
        self::assertSame($day, $inbound->day);
        self::assertSame(WikiDailyDataset::Inbound, $inbound->dataset);
        self::assertSame(WikiDailyCollectionStatus::NotCollected, $inbound->status());
    }
}
