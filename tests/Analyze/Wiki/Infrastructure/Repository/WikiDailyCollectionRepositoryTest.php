<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Infrastructure\Repository;

use Application\Models\Analyze\Wiki\WikiDailyCollection as CollectionModel;
use Application\Models\Analyze\Wiki\WikiDailyTraffic as TrafficModel;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionStatus;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Analyze\Wiki\Infrastructure\Factory\WikiDailyCollectionFactory;
use Source\Analyze\Wiki\Infrastructure\Repository\WikiDailyCollectionRepository;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Source\Shared\Infrastructure\Service\Uuid\UuidGenerator;
use Tests\Helper\AnalyzeWikiMetrics;
use Tests\TestCase;

#[Group('useDb')]
class WikiDailyCollectionRepositoryTest extends TestCase
{
    public function testSchemaKeysTrafficByCollectionAndWiki(): void
    {
        self::assertTrue(Schema::hasIndex('analyze_wiki_daily_collections', ['id'], 'primary'));
        self::assertTrue(Schema::hasIndex('analyze_wiki_daily_collections', ['day', 'dataset'], 'unique'));
        self::assertTrue(Schema::hasIndex('analyze_wiki_daily_traffic', ['collection_id', 'wiki_identifier'], 'primary'));
        $foreignKeys = Schema::getForeignKeys('analyze_wiki_daily_traffic');
        self::assertCount(1, $foreignKeys);
        self::assertSame(['collection_id'], $foreignKeys[0]['columns']);
        self::assertSame('analyze_wiki_daily_collections', $foreignKeys[0]['foreign_table']);
        self::assertSame(['id'], $foreignKeys[0]['foreign_columns']);
    }

    public function testRestoresTrafficAndKeepsTheSameIdentityAsCollectionStatusChanges(): void
    {
        $repository = new WikiDailyCollectionRepository();
        $factory = new WikiDailyCollectionFactory(new UuidGenerator());
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000001');
        $row = new WikiDailyTraffic($wiki, [['category' => 'wiki', 'counterpart' => '', 'count' => 3]], ['missing_details']);
        $snapshot = new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, $now, [$row], 'previous-dictionary');
        $inbound = $factory->create($day, WikiDailyDataset::Inbound);
        $inbound->recordTraffic($snapshot);
        $outbound = $factory->create($day, WikiDailyDataset::Outbound);
        $outboundRow = new WikiDailyTraffic($wiki, [['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 8]]);
        $outbound->recordTraffic(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Outbound, $now, [$outboundRow]));
        $otherDay = $factory->create($day->next(), WikiDailyDataset::Inbound);
        $otherDay->recordTraffic(new WikiDailyTrafficSnapshot($day->next(), WikiTrafficDirection::Inbound, $now, [$row]));

        self::assertNull($repository->find($day, WikiDailyDataset::Inbound));
        $repository->save($outbound);
        $repository->save($otherDay);
        $repository->save($inbound);
        $repository->save($inbound);
        self::assertEquals($inbound, $repository->find($day, WikiDailyDataset::Inbound));
        self::assertSame(3, TrafficModel::query()->count());
        self::assertSame('incomplete', TrafficModel::query()->where('collection_id', (string) $inbound->identifier)->value('status'));
        self::assertSame('complete', TrafficModel::query()->where('collection_id', (string) $outbound->identifier)->value('status'));

        $inbound->markMissing();
        $repository->save($inbound);
        $restored = $repository->find($day, WikiDailyDataset::Inbound);
        self::assertNotNull($restored);
        self::assertEquals($inbound, $restored);
        self::assertNull($restored->current());
        self::assertEquals($snapshot, $restored->lastConfirmed());

        $inbound->markUnmeasured();
        $repository->save($inbound);
        $restored = $repository->find($day, WikiDailyDataset::Inbound);
        self::assertNotNull($restored);
        self::assertSame(WikiDailyCollectionStatus::NotCollected, $restored->status());
        self::assertEquals($inbound->identifier, $restored->identifier);
        self::assertNull($restored->current());
        self::assertEquals($snapshot, $restored->lastConfirmed());
        self::assertSame(3, CollectionModel::query()->count());
        self::assertSame(3, TrafficModel::query()->count());
        self::assertEquals($outbound, $repository->find($day, WikiDailyDataset::Outbound));
        self::assertEquals($otherDay, $repository->find($day->next(), WikiDailyDataset::Inbound));
    }

    public function testStoresSummaryCollectionAndRetainsPreviousCollectionTimeOnFailure(): void
    {
        $repository = new WikiDailyCollectionRepository();
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $collection = (new WikiDailyCollectionFactory(new UuidGenerator()))->create($day, WikiDailyDataset::Summary);
        self::assertNull($repository->find($day, WikiDailyDataset::Summary));

        $collection->markMissing();
        $repository->save($collection);
        self::assertEquals($collection, $repository->find($day, WikiDailyDataset::Summary));

        $collection->recordSummary($now);
        $repository->save($collection);
        self::assertEquals($collection, $repository->find($day, WikiDailyDataset::Summary));

        $collection->markMissing();
        $repository->save($collection);
        self::assertEquals($collection, $repository->find($day, WikiDailyDataset::Summary));
        self::assertNull($repository->find($day->next(), WikiDailyDataset::Summary));
    }
}
