<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Infrastructure\Repository;

use Application\Models\Analyze\Wiki\WikiDailyTraffic as TrafficModel;
use Application\Models\Analyze\Wiki\WikiDailyTrafficReport as ReportModel;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Analyze\Wiki\Infrastructure\Factory\WikiDailyTrafficReportFactory;
use Source\Analyze\Wiki\Infrastructure\Repository\WikiDailyTrafficReportRepository;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Source\Shared\Infrastructure\Service\Uuid\UuidGenerator;
use Tests\Helper\AnalyzeWikiMetrics;
use Tests\TestCase;

#[Group('useDb')]
class WikiDailyTrafficReportRepositoryTest extends TestCase
{
    public function testSchemaKeysTrafficByReportAndWiki(): void
    {
        self::assertTrue(Schema::hasIndex('analyze_wiki_daily_traffic_reports', ['id'], 'primary'));
        self::assertTrue(Schema::hasIndex('analyze_wiki_daily_traffic_reports', ['day', 'direction'], 'unique'));
        self::assertTrue(Schema::hasIndex('analyze_wiki_daily_traffic', ['report_id', 'wiki_identifier'], 'primary'));
        $foreignKeys = Schema::getForeignKeys('analyze_wiki_daily_traffic');
        self::assertCount(1, $foreignKeys);
        self::assertSame(['report_id'], $foreignKeys[0]['columns']);
        self::assertSame('analyze_wiki_daily_traffic_reports', $foreignKeys[0]['foreign_table']);
        self::assertSame(['id'], $foreignKeys[0]['foreign_columns']);
    }

    public function testRestoresTrafficAndKeepsTheSameIdentityWhenItBecomesUnmeasured(): void
    {
        $repository = new WikiDailyTrafficReportRepository();
        $factory = new WikiDailyTrafficReportFactory(new UuidGenerator());
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000001');
        $row = new WikiDailyTraffic($wiki, [['category' => 'wiki', 'counterpart' => '', 'count' => 3]], ['missing_details']);
        $snapshot = new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, $now, [$row], 'previous-dictionary');
        $inbound = $factory->create($day, WikiTrafficDirection::Inbound);
        $inbound->recordSnapshot($snapshot);
        $outbound = $factory->create($day, WikiTrafficDirection::Outbound);
        $outboundRow = new WikiDailyTraffic($wiki, [['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 8]]);
        $outbound->recordSnapshot(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Outbound, $now, [$outboundRow]));
        $otherDay = $factory->create($day->next(), WikiTrafficDirection::Inbound);
        $otherDay->recordSnapshot(new WikiDailyTrafficSnapshot($day->next(), WikiTrafficDirection::Inbound, $now, [$row]));

        self::assertNull($repository->find($day, WikiTrafficDirection::Inbound));
        $repository->save($outbound);
        $repository->save($otherDay);
        $repository->save($inbound);
        $repository->save($inbound);
        self::assertEquals($inbound, $repository->find($day, WikiTrafficDirection::Inbound));
        self::assertSame(3, TrafficModel::query()->count());
        self::assertSame('incomplete', TrafficModel::query()->where('report_id', (string) $inbound->identifier)->value('status'));
        self::assertSame('complete', TrafficModel::query()->where('report_id', (string) $outbound->identifier)->value('status'));

        $inbound->markUnmeasured();
        $repository->save($inbound);
        $restored = $repository->find($day, WikiTrafficDirection::Inbound);
        self::assertNotNull($restored);
        self::assertFalse($restored->isMeasured());
        self::assertEquals($inbound->identifier, $restored->identifier);
        self::assertNull($restored->current());
        self::assertEquals($snapshot, $restored->lastConfirmed());
        self::assertSame(3, ReportModel::query()->count());
        self::assertSame(3, TrafficModel::query()->count());
        self::assertEquals($outbound, $repository->find($day, WikiTrafficDirection::Outbound));
        self::assertEquals($otherDay, $repository->find($day->next(), WikiTrafficDirection::Inbound));
    }
}
