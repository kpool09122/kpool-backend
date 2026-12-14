<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Application\Models\Analyze\Wiki\WikiDailySummary as SummaryModel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Application\Exception\IncompleteDailyMetricsException;
use Source\Analyze\Wiki\Application\Service\DailyMetricsFetchServiceInterface;
use Source\Analyze\Wiki\Application\Service\DailyTrafficFetchServiceInterface;
use Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary\ImportWikiDailySummary;
use Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary\ImportWikiDailySummaryInput;
use Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary\ImportWikiDailySummaryOutput;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyCollection;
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
class ImportWikiDailyTrafficTest extends TestCase
{
    public function testEmptyReportsAreUnmeasuredEvenWhenThereAreSummaryRows(): void
    {
        $day = new UtcDate('2020-01-01');
        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->once()->andReturnUsing(fn () => AnalyzeWikiMetrics::dataset($day));
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $traffic->shouldReceive('fetch')->twice()->andReturn([]);
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        DB::transaction(fn () => $usecase->process(new ImportWikiDailySummaryInput($day, AnalyzeWikiMetrics::now()), new ImportWikiDailySummaryOutput()));
        $repository = new WikiDailyCollectionRepository();
        foreach (WikiTrafficDirection::cases() as $direction) {
            $collection = $repository->find($day, WikiDailyDataset::from($direction->value));
            self::assertNotNull($collection);
            self::assertSame(WikiDailyCollectionStatus::NotCollected, $collection->status());
            self::assertNull($collection->current());
            self::assertNull($collection->lastConfirmed());
        }
        $summary = (new WikiDailyCollectionRepository())->find($day, WikiDailyDataset::Summary);
        self::assertNotNull($summary);
        self::assertSame(WikiDailyCollectionStatus::Measured, $summary->status());
        self::assertSame(1, SummaryModel::query()->count());
    }

    public function testEmptyReportPreservesTheLastConfirmedSnapshotAsHistorical(): void
    {
        $day = new UtcDate('2020-01-01');
        $repository = new WikiDailyCollectionRepository();
        $old = new WikiDailyTraffic(new WikiIdentifier('69200000-0000-7000-8000-000000000001'), [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 3]]);
        $confirmedCollection = $this->measured(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, AnalyzeWikiMetrics::now(), [$old]));
        $repository->save($confirmedCollection);
        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->once()->andReturnUsing(fn () => AnalyzeWikiMetrics::dataset($day));
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $traffic->shouldReceive('fetch')->twice()->andReturn([]);
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        DB::transaction(fn () => $usecase->process(new ImportWikiDailySummaryInput($day, AnalyzeWikiMetrics::now()), new ImportWikiDailySummaryOutput()));
        $unmeasured = $repository->find($day, WikiDailyDataset::Inbound);
        self::assertSame(WikiDailyCollectionStatus::NotCollected, $unmeasured?->status());
        self::assertNull($unmeasured->current());
        self::assertEquals($confirmedCollection->lastConfirmed(), $unmeasured->lastConfirmed());
        self::assertSame(1, SummaryModel::query()->count());
    }

    public function testTrafficAcquisitionFailureRetainsConfirmedDataAndRerunRecovers(): void
    {
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000001');
        $repository = new WikiDailyCollectionRepository();
        $old = new WikiDailyTraffic($wiki, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 3]]);
        $outbound = new WikiDailyTraffic($wiki, [['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 7]]);
        $otherWiki = new WikiIdentifier('69200000-0000-7000-8000-000000000013');
        $observed = new WikiDailyTraffic($otherWiki, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 5]]);
        $original = $this->measured(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, $now, [$old]));
        $repository->save($original);

        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->twice()->andReturnUsing(fn () => AnalyzeWikiMetrics::dataset($day));
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Inbound)->once()->andThrow(new IncompleteDailyMetricsException());
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Inbound)->once()->andReturn([$observed]);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Outbound)->twice()->andReturn([$outbound]);
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        $input = new ImportWikiDailySummaryInput($day, $now);

        $output = new ImportWikiDailySummaryOutput();
        DB::transaction(fn () => $usecase->process($input, $output));
        self::assertInstanceOf(IncompleteDailyMetricsException::class, $output->failures()['inbound']);
        self::assertEquals([$outbound], $repository->find($day, WikiDailyDataset::Outbound)?->current()?->traffic);
        $missing = $repository->find($day, WikiDailyDataset::Inbound);
        self::assertNotNull($missing);
        self::assertSame(WikiDailyCollectionStatus::Missing, $missing->status());
        self::assertEquals($original->identifier, $missing->identifier);
        self::assertNull($missing->current());
        self::assertEquals($now, $missing->lastConfirmed()?->collectedAt);
        self::assertEquals([$old], $missing->lastConfirmed()?->traffic);
        self::assertSame(1, SummaryModel::query()->count());

        DB::transaction(fn () => $usecase->process($input, new ImportWikiDailySummaryOutput()));
        $collected = $repository->find($day, WikiDailyDataset::Inbound);
        self::assertNotNull($collected);
        self::assertSame(WikiDailyCollectionStatus::Measured, $collected->status());
        self::assertEquals($original->identifier, $collected->identifier);
        self::assertSame(0, $collected->current()?->traffic[0]->total());
        self::assertSame(5, $collected->current()->traffic[1]->total());
    }

    public function testMissingSummaryAndOutboundAreDistinctFromUnmeasuredInbound(): void
    {
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->once()->andThrow(new IncompleteDailyMetricsException());
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Inbound)->once()->andReturn([]);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Outbound)->once()->andThrow(new IncompleteDailyMetricsException());
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        $output = new ImportWikiDailySummaryOutput();

        DB::transaction(fn () => $usecase->process(new ImportWikiDailySummaryInput($day, $now), $output));

        self::assertSame(['summary', 'outbound'], array_keys($output->failures()));
        self::assertSame(0, SummaryModel::query()->count());
        $summary = (new WikiDailyCollectionRepository())->find($day, WikiDailyDataset::Summary);
        self::assertNotNull($summary);
        self::assertSame(WikiDailyCollectionStatus::Missing, $summary->status());
        self::assertNull($summary->lastCollectedAt());

        $repository = new WikiDailyCollectionRepository();
        $outbound = $repository->find($day, WikiDailyDataset::Outbound);
        self::assertNotNull($outbound);
        self::assertSame(WikiDailyCollectionStatus::Missing, $outbound->status());
        self::assertNull($outbound->lastConfirmed());
        $inbound = $repository->find($day, WikiDailyDataset::Inbound);
        self::assertNotNull($inbound);
        self::assertSame(WikiDailyCollectionStatus::NotCollected, $inbound->status());
        self::assertNull($inbound->current());
        self::assertNull($inbound->lastConfirmed());
    }

    public function testLateTrafficWriteFailureRollsBackEarlierSummaryWriteAndTrafficDeletion(): void
    {
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $repository = new WikiDailyCollectionRepository();
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000001');
        $old = new WikiDailyTraffic($wiki, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 3]]);
        $confirmedCollection = $this->measured(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, $now, [$old]));
        $repository->save($confirmedCollection);
        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->once()->andReturnUsing(fn () => AnalyzeWikiMetrics::dataset($day, ['wiki_views' => '9']));
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $updated = new WikiDailyTraffic($wiki, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 20]]);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Inbound)->once()->andReturn([$updated]);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Outbound)->once()->andReturn([]);
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        DB::statement('ALTER TABLE analyze_wiki_daily_traffic ADD CONSTRAINT injected_failure CHECK (total < 20)');
        $wrote = false;
        SummaryModel::saved(static function () use (&$wrote): void {
            $wrote = SummaryModel::query()->value('views') === '9.000000000';
        });

        try {
            DB::transaction(fn () => $usecase->process(new ImportWikiDailySummaryInput($day, $now), new ImportWikiDailySummaryOutput()));
            self::fail('Expected late database failure.');
        } catch (QueryException) {
            self::assertTrue($wrote, 'The earlier summary must really be written before the injected failure.');
            self::assertSame(0, SummaryModel::query()->count());
            self::assertEquals($confirmedCollection, $repository->find($day, WikiDailyDataset::Inbound));
        } finally {
            SummaryModel::flushEventListeners();
        }
    }

    public function testNonemptyTrafficReportRecordsZeroForWikiMissingFromTheReport(): void
    {
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->twice()->andReturnUsing(fn () => AnalyzeWikiMetrics::dataset($day));
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $snapshot = new WikiDailyTraffic(new WikiIdentifier('69200000-0000-7000-8000-000000000013'), [['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 7]]);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Inbound)->twice()->andReturn([]);
        $traffic->shouldReceive('fetch')->with($day, $now, 1000, WikiTrafficDirection::Outbound)->twice()->andReturn([$snapshot]);
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        $input = new ImportWikiDailySummaryInput($day, $now);
        $repository = new WikiDailyCollectionRepository();
        for ($i = 0; $i < 2; $i++) {
            DB::transaction(fn () => $usecase->process($input, new ImportWikiDailySummaryOutput()));
            self::assertSame(WikiDailyCollectionStatus::NotCollected, $repository->find($day, WikiDailyDataset::Inbound)?->status());
            $outbound = $repository->find($day, WikiDailyDataset::Outbound)?->current();
            self::assertNotNull($outbound);
            self::assertSame(0, $outbound->traffic[0]->total());
            self::assertSame(7, $outbound->traffic[1]->total());
            self::assertSame('5.000000000', DB::table('analyze_wiki_daily_summaries')->value('views'));
        }
    }

    private function measured(WikiDailyTrafficSnapshot $snapshot): WikiDailyCollection
    {
        $collection = (new WikiDailyCollectionFactory(new UuidGenerator()))->create($snapshot->day, WikiDailyDataset::from($snapshot->direction->value));
        $collection->recordTraffic($snapshot);

        return $collection;
    }
}
