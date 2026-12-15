<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\Entity;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyCollection;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Tests\Helper\AnalyzeWikiMetrics;

class WikiDailyCollectionTest extends TestCase
{
    public function testTrafficStateTransitionsKeepIdentityAndLastConfirmedSnapshot(): void
    {
        $collection = $this->collection(WikiDailyDataset::Inbound);
        $identifier = $collection->identifier;
        self::assertFalse($collection->isMeasured());
        self::assertNull($collection->lastConfirmed());

        $snapshot = new WikiDailyTrafficSnapshot($collection->day, WikiTrafficDirection::Inbound, AnalyzeWikiMetrics::now(), []);
        $collection->recordTraffic($snapshot);
        self::assertTrue($collection->isMeasured());
        self::assertSame($snapshot, $collection->current());

        $collection->markUnmeasured();
        self::assertFalse($collection->isMeasured());
        self::assertNull($collection->current());
        self::assertSame($snapshot, $collection->lastConfirmed());

        self::assertSame($identifier, $collection->identifier);
    }

    public function testSummaryRecordsCollectionTimeAndIdentity(): void
    {
        $collection = $this->collection(WikiDailyDataset::Summary);
        $identifier = $collection->identifier;
        $now = AnalyzeWikiMetrics::now();
        $collection->recordSummary($now);
        self::assertTrue($collection->isMeasured());

        self::assertSame($now, $collection->lastCollectedAt());
        self::assertSame($identifier, $collection->identifier);
    }

    public function testDoesNotAcceptTrafficFromAnotherDayOrDirection(): void
    {
        $collection = $this->collection(WikiDailyDataset::Inbound);
        $this->expectException(InvalidArgumentException::class);
        $collection->recordTraffic(new WikiDailyTrafficSnapshot($collection->day->next(), WikiTrafficDirection::Outbound, AnalyzeWikiMetrics::now(), []));
    }

    private function collection(WikiDailyDataset $dataset): WikiDailyCollection
    {
        return new WikiDailyCollection(
            new WikiDailyCollectionIdentifier('69200000-0000-7000-8000-000000000001'),
            new UtcDate('2020-01-01'),
            $dataset,
        );
    }
}
