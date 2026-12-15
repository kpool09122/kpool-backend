<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Infrastructure\Query;

use Application\Models\Analyze\Wiki\WikiDailyTraffic as TrafficModel;
use Application\Models\Analyze\Wiki\WikiDailyTrafficReport as ReportModel;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Analyze\Shared\Domain\ValueObject\ReportingPeriod;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInput;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInterface;
use Source\Analyze\Wiki\Application\UseCase\Query\WikiTrafficReportReadModel;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Analyze\Wiki\Infrastructure\Factory\WikiDailyTrafficReportFactory;
use Source\Analyze\Wiki\Infrastructure\Repository\WikiDailyTrafficReportRepository;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Source\Shared\Infrastructure\Service\Uuid\UuidGenerator;
use Tests\Helper\AnalyzeWikiMetrics;
use Tests\Helper\CreateAnalyzePrincipal;
use Tests\Helper\CreateWiki;
use Tests\TestCase;

/** @phpstan-import-type TrafficReport from WikiTrafficReportReadModel */
#[Group('useDb')]
class GetWikiTrafficReportTest extends TestCase
{
    private const string WIKI = '69200000-0000-7000-8000-000000000001';

    public function testPercentagesUsePeriodCountsNotDailyAveragesAndSeparateClickDenominator(): void
    {
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, [['category' => 'search_google', 'counterpart' => '', 'count' => 1]]);
        $this->save('2020-01-02', WikiTrafficDirection::Inbound, [
            ['category' => 'search_google', 'counterpart' => '', 'count' => 1],
            ['category' => 'direct_unknown', 'counterpart' => '', 'count' => 8],
        ]);
        $this->save('2020-01-01', WikiTrafficDirection::Outbound, [['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 3]]);
        $this->save('2020-01-02', WikiTrafficDirection::Outbound, []);
        $data = $this->report();
        self::assertSame('10', $data['inbound']['denominator']);
        self::assertSame('measured', $data['inbound']['availability']);
        $categories = array_column($data['inbound']['categories'], null, 'category');
        self::assertSame('2', $categories['search_google']['count']);
        self::assertSame('20.0', $categories['search_google']['percentage']);
        self::assertSame('80.0', $categories['direct_unknown']['percentage']);
        self::assertSame('3', $data['outbound']['denominator']);
        self::assertSame('100.0', array_column($data['outbound']['categories'], null, 'category')['external_other']['percentage']);
    }

    public function testWikiLabelsAndUnknownDetailsNeverLoseCounts(): void
    {
        $other = '69200000-0000-7000-8000-000000000002';
        $deleted = '69200000-0000-7000-8000-000000000003';
        CreateWiki::create(self::WIKI, 'group', ['title' => 'SEOタイトル', 'language' => 'ja'], ['name' => '対象']);
        CreateWiki::create($other, 'talent', ['title' => null, 'language' => 'en'], ['name' => 'Other']);
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, [
            ['category' => 'wiki', 'counterpart' => $other, 'count' => 2],
            ['category' => 'wiki', 'counterpart' => $deleted, 'count' => 1],
            ['category' => 'wiki', 'counterpart' => 'unknown', 'count' => 1],
        ]);
        $this->save('2020-01-02', WikiTrafficDirection::Inbound, []);
        $data = $this->report();
        self::assertSame(['wikiIdentifier' => self::WIKI, 'displayName' => '対象', 'language' => 'ja'], $data['wiki']);
        $category = array_column($data['inbound']['categories'], null, 'category')['wiki'];
        self::assertSame('4', $category['count']);
        self::assertSame(['wikiIdentifier' => $other, 'displayName' => 'Other', 'language' => 'en'], $category['breakdown'][0]['wiki']);
        self::assertSame(['wikiIdentifier' => $deleted, 'displayName' => null, 'language' => null], $category['breakdown'][1]['wiki']);
        self::assertSame('unknown', $category['breakdown'][2]['counterpart']);
        self::assertNull($category['breakdown'][2]['wiki']);
    }

    public function testUncollectedDaysAndQualitySuppressEveryPercentageButRetainKnownCounts(): void
    {
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 7]], ['sampled']);
        $data = $this->report();
        self::assertSame('incomplete', $data['inbound']['availability']);
        self::assertSame('7', $data['inbound']['denominator']);
        self::assertSame(['not_collected', 'sampled'], $data['inbound']['quality']);
        self::assertSame(['incomplete', 'not_collected'], array_column($data['inbound']['days'], 'availability'));
        foreach ($data['inbound']['categories'] as $category) {
            self::assertNull($category['percentage']);
        }
        self::assertSame('not_collected', $data['outbound']['availability']);
        self::assertNull($data['outbound']['denominator']);
        self::assertNull($data['outbound']['updatedAt']);
    }

    public function testGlobalEmptySuccessMeansMeasuredZeroAndNeverCollectedIsNull(): void
    {
        foreach (['2020-01-01', '2020-01-02'] as $date) {
            $this->save($date, WikiTrafficDirection::Inbound, []);
        }
        TrafficModel::query()->delete();
        $data = $this->report();
        self::assertSame('0', $data['inbound']['denominator']);
        self::assertSame('measured', $data['inbound']['availability']);
        self::assertSame(['0', '0'], array_column($data['inbound']['days'], 'denominator'));
        foreach ($data['inbound']['categories'] as $category) {
            self::assertSame('0', $category['count']);
            self::assertNull($category['percentage']);
            self::assertSame([], $category['breakdown']);
        }
        self::assertNull($data['outbound']['denominator']);
    }

    public function testStoredClassificationsDomainsAndAllDetailsRemainIntactWithDeterministicOrder(): void
    {
        $this->save('2020-01-01', WikiTrafficDirection::Outbound, [
            ['category' => 'external_other', 'counterpart' => 'z.example', 'count' => 1],
            ['category' => 'external_other', 'counterpart' => 'a.example', 'count' => 1],
            ['category' => 'search_google', 'counterpart' => '', 'count' => 1],
        ]);
        $this->save('2020-01-02', WikiTrafficDirection::Outbound, []);
        $data = $this->report();
        $categories = array_column($data['outbound']['categories'], null, 'category');
        self::assertSame('3', $data['outbound']['denominator']);
        self::assertSame('33.3', $categories['search_google']['percentage']);
        self::assertSame('66.7', $categories['external_other']['percentage']);
        self::assertSame(['a.example', 'z.example'], array_column($categories['external_other']['breakdown'], 'domain'));
        self::assertSame(['33.3', '33.3'], array_column($categories['external_other']['breakdown'], 'percentage'));
        self::assertSame(3, array_sum(array_map('intval', array_column($data['outbound']['categories'], 'count'))));
    }

    public function testScopeExcludesOtherWikiAndDatesAndRefreshReadsFreshValues(): void
    {
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 2]]);
        $this->save('2019-12-31', WikiTrafficDirection::Inbound, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 100]]);
        $this->save('2020-01-03', WikiTrafficDirection::Inbound, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 100]]);
        self::assertSame('2', $this->report()['inbound']['denominator']);
        TrafficModel::query()->where('wiki_identifier', self::WIKI)->update(['wiki_identifier' => '69200000-0000-7000-8000-000000000002']);
        self::assertSame('0', $this->report()['inbound']['denominator']);
    }

    public function testUnmeasuredSnapshotRetainsCountsAndTimestampButCannotShowPercentages(): void
    {
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 4]]);
        $this->save('2020-01-02', WikiTrafficDirection::Inbound, []);
        $before = $this->report();
        ReportModel::query()->where('day', '2020-01-01')->update(['measured' => false]);
        $data = $this->report();
        self::assertSame('4', $data['inbound']['denominator']);
        self::assertSame('incomplete', $data['inbound']['availability']);
        self::assertSame(['unmeasured'], $data['inbound']['quality']);
        self::assertSame($before['inbound']['updatedAt'], $data['inbound']['updatedAt']);
        self::assertNull(array_column($data['inbound']['categories'], null, 'category')['direct_unknown']['percentage']);
    }

    /** @return iterable<string, array{string}> */
    public static function versionColumns(): iterable
    {
        yield 'classification' => ['classification_version'];
        yield 'schema' => ['schema_version'];
    }

    #[DataProvider('versionColumns')]
    public function testMixedDefinitionVersionsNeverProduceCompletePercentages(string $column): void
    {
        foreach (['2020-01-01', '2020-01-02'] as $date) {
            $this->save($date, WikiTrafficDirection::Inbound, [['category' => 'direct_unknown', 'counterpart' => '', 'count' => 1]]);
        }
        ReportModel::query()->where('day', '2020-01-02')->update([$column => 'different']);
        $data = $this->report();
        self::assertSame('2', $data['inbound']['denominator']);
        self::assertSame('incomplete', $data['inbound']['availability']);
        self::assertSame(['definition_mismatch'], $data['inbound']['quality']);
        self::assertNull(array_column($data['inbound']['categories'], null, 'category')['direct_unknown']['percentage']);
    }

    public function testExactHalfUpRoundingAndIntegerTotalsBeyondMachineRange(): void
    {
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, [
            ['category' => 'direct_unknown', 'counterpart' => '', 'count' => 1],
            ['category' => 'internal_other', 'counterpart' => '', 'count' => 1999],
        ]);
        $this->save('2020-01-02', WikiTrafficDirection::Inbound, []);
        foreach (['2020-01-01', '2020-01-02'] as $date) {
            $this->save($date, WikiTrafficDirection::Outbound, [['category' => 'external_other', 'counterpart' => 'example.org', 'count' => PHP_INT_MAX]]);
        }
        $data = $this->report();
        self::assertSame('0.1', array_column($data['inbound']['categories'], null, 'category')['direct_unknown']['percentage']);
        self::assertSame('18446744073709551614', $data['outbound']['denominator']);
        self::assertSame('100.0', array_column($data['outbound']['categories'], null, 'category')['external_other']['percentage']);
    }

    public function testLabelResolutionUsesOneBatchAndNeverQueriesPerDetail(): void
    {
        $buckets = [];
        for ($index = 1; $index <= 50; $index++) {
            $identifier = sprintf('69200000-0000-7000-8000-%012d', $index);
            CreateWiki::create($identifier, ['talent', 'group', 'agency', 'song'][$index % 4], ['language' => 'ja', 'slug' => 'wiki-' . $index], ['name' => 'Wiki ' . $index]);
            $buckets[] = ['category' => 'wiki', 'counterpart' => $identifier, 'count' => 1];
        }
        $this->save('2020-01-01', WikiTrafficDirection::Inbound, $buckets);
        $this->save('2020-01-02', WikiTrafficDirection::Inbound, []);
        $principal = CreateAnalyzePrincipal::create();
        $period = new ReportingPeriod(new UtcDate('2020-01-01'), new UtcDate('2020-01-02'), AnalyzeWikiMetrics::now());
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $data = $this->app()->make(GetWikiTrafficReportInterface::class)->process(new GetWikiTrafficReportInput($principal->principalIdentifier(), $period, new WikiIdentifier(self::WIKI)))->toArray();
            $queries = DB::getQueryLog();
            $labelQueries = array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'from "wikis"'));
            self::assertCount(1, $labelQueries);
            self::assertLessThanOrEqual(16, count($queries));
            self::assertSame('50', $data['inbound']['denominator']);
            self::assertCount(50, $data['inbound']['categories'][0]['breakdown']);
            self::assertSame('2.0', $data['inbound']['categories'][0]['breakdown'][0]['percentage']);
            foreach ($data['inbound']['categories'][0]['breakdown'] as $index => $detail) {
                self::assertNotNull($detail['wiki']);
                self::assertSame('Wiki ' . ($index + 1), $detail['wiki']['displayName']);
                self::assertSame('ja', $detail['wiki']['language']);
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    /** @return TrafficReport */
    private function report(): array
    {
        $principal = CreateAnalyzePrincipal::create();
        $period = new ReportingPeriod(new UtcDate('2020-01-01'), new UtcDate('2020-01-02'), AnalyzeWikiMetrics::now());

        return $this->app()->make(GetWikiTrafficReportInterface::class)->process(new GetWikiTrafficReportInput($principal->principalIdentifier(), $period, new WikiIdentifier(self::WIKI)))->toArray();
    }

    /** @param list<array{category: string, counterpart: string, count: int}> $breakdown
     * @param list<string> $quality
     */
    private function save(string $date, WikiTrafficDirection $direction, array $breakdown, array $quality = []): void
    {
        $day = new UtcDate($date);
        $report = (new WikiDailyTrafficReportFactory(new UuidGenerator()))->create($day, $direction);
        $report->recordSnapshot(new WikiDailyTrafficSnapshot($day, $direction, AnalyzeWikiMetrics::now(), [new WikiDailyTraffic(new WikiIdentifier(self::WIKI), $breakdown, $quality)]));
        (new WikiDailyTrafficReportRepository())->save($report);
    }
}
