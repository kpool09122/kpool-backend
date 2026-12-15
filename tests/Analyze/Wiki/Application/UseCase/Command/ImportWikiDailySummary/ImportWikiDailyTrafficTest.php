<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Application\Models\Analyze\Wiki\WikiDailySummary as SummaryModel;
use Application\Models\Analyze\Wiki\WikiDailyTrafficReport as ReportModel;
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
use Source\Analyze\Wiki\Domain\Entity\WikiDailyTrafficReport;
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
        $repository = new WikiDailyTrafficReportRepository();
        foreach (WikiTrafficDirection::cases() as $direction) {
            $report = $repository->find($day, $direction);
            self::assertNotNull($report);
            self::assertFalse($report->isMeasured());
            self::assertNull($report->current());
            self::assertNull($report->lastConfirmed());
        }
        self::assertSame(2, ReportModel::query()->where('day', (string) $day)->count());
        self::assertSame(1, SummaryModel::query()->count());
    }

    public function testEmptyReportPreservesTheLastConfirmedSnapshotAsHistorical(): void
    {
        $day = new UtcDate('2020-01-01');
        $repository = new WikiDailyTrafficReportRepository();
        $old = new WikiDailyTraffic(new WikiIdentifier('69200000-0000-7000-8000-000000000001'), [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 3]]);
        $confirmedReport = $this->measured(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, AnalyzeWikiMetrics::now(), [$old]));
        $repository->save($confirmedReport);
        $metrics = Mockery::mock(DailyMetricsFetchServiceInterface::class);
        $metrics->shouldReceive('fetchSummary')->once()->andReturnUsing(fn () => AnalyzeWikiMetrics::dataset($day));
        $traffic = Mockery::mock(DailyTrafficFetchServiceInterface::class);
        $traffic->shouldReceive('fetch')->twice()->andReturn([]);
        $this->app()->instance(DailyMetricsFetchServiceInterface::class, $metrics);
        $this->app()->instance(DailyTrafficFetchServiceInterface::class, $traffic);
        $usecase = $this->app()->make(ImportWikiDailySummary::class);
        DB::transaction(fn () => $usecase->process(new ImportWikiDailySummaryInput($day, AnalyzeWikiMetrics::now()), new ImportWikiDailySummaryOutput()));
        $unmeasured = $repository->find($day, WikiTrafficDirection::Inbound);
        self::assertNotNull($unmeasured);
        self::assertFalse($unmeasured->isMeasured());
        self::assertNull($unmeasured->current());
        self::assertEquals($confirmedReport->lastConfirmed(), $unmeasured->lastConfirmed());
        self::assertSame(1, SummaryModel::query()->count());
    }

    public function testTrafficAcquisitionFailureRetainsConfirmedDataAndRerunRecovers(): void
    {
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000001');
        $repository = new WikiDailyTrafficReportRepository();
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
        self::assertEquals([$outbound], $repository->find($day, WikiTrafficDirection::Outbound)?->current()?->traffic);
        $retained = $repository->find($day, WikiTrafficDirection::Inbound);
        self::assertEquals($original, $retained);
        self::assertEquals([$old], $retained?->current()?->traffic);
        self::assertSame(1, SummaryModel::query()->count());

        DB::transaction(fn () => $usecase->process($input, new ImportWikiDailySummaryOutput()));
        $collected = $repository->find($day, WikiTrafficDirection::Inbound);
        self::assertNotNull($collected);
        self::assertTrue($collected->isMeasured());
        self::assertEquals($original->identifier, $collected->identifier);
        self::assertSame(0, $collected->current()?->traffic[0]->total());
        self::assertSame(5, $collected->current()->traffic[1]->total());
    }

    public function testAcquisitionFailuresDoNotCreateReports(): void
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
        $repository = new WikiDailyTrafficReportRepository();
        self::assertNull($repository->find($day, WikiTrafficDirection::Outbound));
        $inbound = $repository->find($day, WikiTrafficDirection::Inbound);
        self::assertNotNull($inbound);
        self::assertFalse($inbound->isMeasured());
        self::assertNull($inbound->current());
        self::assertNull($inbound->lastConfirmed());
    }

    public function testLateTrafficWriteFailureRollsBackEarlierSummaryWriteAndTrafficDeletion(): void
    {
        $day = new UtcDate('2020-01-01');
        $now = AnalyzeWikiMetrics::now();
        $repository = new WikiDailyTrafficReportRepository();
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000001');
        $old = new WikiDailyTraffic($wiki, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 3]]);
        $confirmedReport = $this->measured(new WikiDailyTrafficSnapshot($day, WikiTrafficDirection::Inbound, $now, [$old]));
        $repository->save($confirmedReport);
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
            self::assertEquals($confirmedReport, $repository->find($day, WikiTrafficDirection::Inbound));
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
        $repository = new WikiDailyTrafficReportRepository();
        for ($i = 0; $i < 2; $i++) {
            DB::transaction(fn () => $usecase->process($input, new ImportWikiDailySummaryOutput()));
            self::assertFalse($repository->find($day, WikiTrafficDirection::Inbound)?->isMeasured());
            $outbound = $repository->find($day, WikiTrafficDirection::Outbound)?->current();
            self::assertNotNull($outbound);
            self::assertSame(0, $outbound->traffic[0]->total());
            self::assertSame(7, $outbound->traffic[1]->total());
            self::assertSame('5.000000000', DB::table('analyze_wiki_daily_summaries')->value('views'));
        }
    }

    private function measured(WikiDailyTrafficSnapshot $snapshot): WikiDailyTrafficReport
    {
        $report = (new WikiDailyTrafficReportFactory(new UuidGenerator()))->create($snapshot->day, $snapshot->direction);
        $report->recordSnapshot($snapshot);

        return $report;
    }
}
