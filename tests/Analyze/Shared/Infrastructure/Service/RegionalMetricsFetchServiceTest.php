<?php

declare(strict_types=1);

namespace Tests\Analyze\Shared\Infrastructure\Service;

use Application\Http\Client\GoogleAnalyticsClient\Exceptions\GoogleAnalyticsRequestFailedException;
use Application\Http\Client\GoogleAnalyticsClient\GoogleAnalyticsClientInterface;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportRequest;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportResponse;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Shared\Infrastructure\Service\RegionalMetricsFetchService;
use Source\Analyze\Shared\Infrastructure\Service\RegionNormalizer;
use Tests\Helper\AnalyticsHttpStub;
use Tests\TestCase;

class RegionalMetricsFetchServiceTest extends TestCase
{
    /** @var list<RunReportRequest> */
    private array $requests = [];

    public function testFetchesWikiEngagementWithSamplesAndWikiAttribution(): void
    {
        config(['app.frontend_url' => 'https://example.test']);
        $http = new AnalyticsHttpStub();
        $http->metadata = ['timeZone' => 'Atlantic/Reykjavik'];
        $observations = (new RegionalMetricsFetchService($http->client(), new RegionNormalizer()))->fetch('wiki', 'engagement_seconds', 'userEngagementDuration', new UtcDate('2020-01-01'), 2);
        self::assertCount(1, $observations);
        self::assertSame('JP-13', $observations[0]->region);
        self::assertSame('1800.250000001', $observations[0]->value);
        self::assertSame(60, $observations[0]->denominator);
        self::assertSame('69200000-0000-7000-8000-000000000001', $observations[0]->wikiIdentifier);
        self::assertSame('ja', $observations[0]->language);
        self::assertStringContainsString('hostName', (string) $http->requests[0]->getBody());
        self::assertStringContainsString('pagePath', (string) $http->requests[0]->getBody());
    }

    public function testRejectsIncompleteRegionalPagination(): void
    {
        config(['app.frontend_url' => 'https://example.test']);
        $http = new AnalyticsHttpStub();
        $http->paginate = true;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Regional report page limit exceeded.');
        (new RegionalMetricsFetchService($http->client(), new RegionNormalizer()))->fetch('app', 'application_users', 'totalUsers', new UtcDate('2020-01-01'), 1);
    }

    public function testRequeriesAliasesAcrossPagesWithoutSummingUsers(): void
    {
        $service = $this->service([
            ['rows' => [['countryId' => 'KR', 'region' => 'Gangwon', 'totalUsers' => '10']], 'rowCount' => 2],
            ['rows' => [['countryId' => 'KR', 'region' => 'Gangwon-do', 'totalUsers' => '8']], 'rowCount' => 2],
            ['rows' => [['totalUsers' => '12']]],
        ]);
        $rows = $service->fetch('app', 'application_users', 'totalUsers', new UtcDate('2020-01-01'), 2);

        self::assertCount(1, $rows);
        self::assertSame('KR-42', $rows[0]->region);
        self::assertSame('12', $rows[0]->value);
        self::assertNull($rows[0]->denominator);
        self::assertSame([], $rows[0]->quality);
        self::assertSame([0, 1, 0], array_map(static fn (RunReportRequest $request): int => $request->offset(), $this->requests));
        $body = $this->body($this->requests[2]);
        self::assertSame([['name' => 'date']], $body['dimensions']);
        self::assertSame('2020-01-01', $this->requests[2]->day());
        self::assertSame(['totalUsers'], $this->requests[2]->metrics());
        self::assertSame([
            'andGroup' => ['expressions' => [
                $this->exact('hostName', 'example.test', false),
                ['andGroup' => ['expressions' => [
                    ['orGroup' => ['expressions' => [
                        ['andGroup' => ['expressions' => [$this->exact('countryId', 'KR'), $this->exact('region', 'Gangwon')]]],
                        ['andGroup' => ['expressions' => [$this->exact('countryId', 'KR'), $this->exact('region', 'Gangwon-do')]]],
                    ]]],
                ]]],
            ]],
        ], $body['dimensionFilter']);
    }

    public function testCombinesUnknownAndUnmappedRegionsAndRetainsBothQualityFlags(): void
    {
        $service = $this->service([
            ['rows' => [
                ['countryId' => 'JP', 'region' => '(not set)', 'totalUsers' => '10'],
                ['countryId' => 'JP', 'region' => 'Unmapped place', 'totalUsers' => '8'],
                ['countryId' => 'JP', 'region' => 'Tokyo', 'totalUsers' => '3'],
                ['countryId' => 'US', 'region' => '(not set)', 'totalUsers' => '4'],
            ]],
            ['rows' => [['totalUsers' => '12']]],
        ]);
        $rows = $service->fetch('app', 'application_users', 'totalUsers', new UtcDate('2020-01-01'), 1);

        self::assertCount(3, $rows);
        self::assertSame('', $rows[0]->region);
        self::assertSame('JP', $rows[0]->country);
        self::assertSame('12', $rows[0]->value);
        self::assertSame(['region_unknown', 'region_unmapped'], $rows[0]->quality);
        self::assertSame('JP-13', $rows[1]->region);
        self::assertSame('3', $rows[1]->value);
        self::assertSame('US', $rows[2]->country);
        self::assertSame('4', $rows[2]->value);
        self::assertCount(2, $this->requests);
    }

    public function testUnknownCountriesKeepTheirSourceCountryAndRegionPairs(): void
    {
        $service = $this->service([
            ['rows' => [
                ['countryId' => 'ZZ', 'region' => 'Place A', 'totalUsers' => '10'],
                ['countryId' => '(not set)', 'region' => 'Place B', 'totalUsers' => '8'],
            ]],
            ['rows' => [['totalUsers' => '12']]],
        ]);
        $rows = $service->fetch('app', 'application_users', 'totalUsers', new UtcDate('2020-01-01'), 1);
        self::assertSame('', $rows[0]->country);
        $filter = json_encode($this->body($this->requests[1])['dimensionFilter'], JSON_THROW_ON_ERROR);
        self::assertStringContainsString(json_encode(['andGroup' => ['expressions' => [$this->exact('countryId', 'ZZ'), $this->exact('region', 'Place A')]]], JSON_THROW_ON_ERROR), $filter);
        self::assertStringContainsString(json_encode(['andGroup' => ['expressions' => [$this->exact('countryId', '(not set)'), $this->exact('region', 'Place B')]]], JSON_THROW_ON_ERROR), $filter);
    }

    public function testWikiAggregationKeepsTargetLanguageAndEngagementSamples(): void
    {
        $wiki = '69200000-0000-7000-8000-000000000001';
        $translation = '69200000-0000-7000-8000-000000000002';
        $target = ['customEvent:wiki_id' => $wiki, 'customEvent:wiki_translation_set_id' => $translation, 'customEvent:wiki_language' => 'ja'];
        $service = $this->service([
            ['rows' => [
                [...$target, 'countryId' => 'KR', 'region' => 'Gangwon', 'totalUsers' => '10', 'userEngagementDuration' => '100.123456789'],
                [...$target, 'countryId' => 'KR', 'region' => 'Gangwon-do', 'totalUsers' => '8', 'userEngagementDuration' => '50.123456789'],
            ]],
            ['rows' => [['totalUsers' => '12', 'userEngagementDuration' => '150.246913578']]],
        ]);
        $rows = $service->fetch('wiki', 'engagement_seconds', 'userEngagementDuration', new UtcDate('2020-01-01'), 1);

        self::assertCount(1, $rows);
        self::assertSame('150.246913578', $rows[0]->value);
        self::assertSame(12, $rows[0]->denominator);
        self::assertSame($wiki, $rows[0]->wikiIdentifier);
        self::assertSame($translation, $rows[0]->translationSetIdentifier);
        self::assertSame('ja', $rows[0]->language);
        $original = $this->body($this->requests[0]);
        $aggregate = $this->body($this->requests[1]);
        /** @var array{andGroup: array{expressions: list<array<string, mixed>>}} $originalFilter */
        $originalFilter = $original['dimensionFilter'];
        /** @var array{andGroup: array{expressions: list<array<string, mixed>>}} $aggregateFilter */
        $aggregateFilter = $aggregate['dimensionFilter'];
        self::assertSame($originalFilter['andGroup']['expressions'], array_slice($aggregateFilter['andGroup']['expressions'], 0, -1));
        $filter = json_encode($aggregateFilter, JSON_THROW_ON_ERROR);
        foreach ($target as $dimension => $value) {
            self::assertStringContainsString(json_encode($this->exact($dimension, $value), JSON_THROW_ON_ERROR), $filter);
        }
        self::assertSame(['userEngagementDuration', 'totalUsers'], $this->requests[1]->metrics());
    }

    public function testRejectsDuplicateSourceRowsInsteadOfHidingBrokenPagination(): void
    {
        $source = ['countryId' => 'JP', 'region' => 'Tokyo', 'totalUsers' => '10'];
        $service = $this->service([
            ['rows' => [$source], 'rowCount' => 2],
            ['rows' => [$source], 'rowCount' => 2],
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Duplicate source regional attribution.');
        $service->fetch('app', 'application_users', 'totalUsers', new UtcDate('2020-01-01'), 2);
    }

    public function testRejectsConflictingWikiTranslationSets(): void
    {
        $target = ['customEvent:wiki_id' => '69200000-0000-7000-8000-000000000001', 'customEvent:wiki_language' => 'ja', 'countryId' => 'KR', 'totalUsers' => '10'];
        $service = $this->service([
            ['rows' => [
                [...$target, 'region' => 'Gangwon', 'customEvent:wiki_translation_set_id' => '69200000-0000-7000-8000-000000000002'],
                [...$target, 'region' => 'Gangwon-do', 'customEvent:wiki_translation_set_id' => '69200000-0000-7000-8000-000000000003'],
            ]],
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Conflicting regional Wiki translation sets.');
        $service->fetch('wiki', 'viewers', 'totalUsers', new UtcDate('2020-01-01'), 1);
    }

    /** @return iterable<string, array{array{rows: list<array<string, string>>, rowCount?: int, timeZone?: string}, string}> */
    public static function invalidAggregations(): iterable
    {
        yield 'empty' => [['rows' => []], RuntimeException::class];
        yield 'partial' => [['rows' => [['totalUsers' => '12']], 'rowCount' => 2], RuntimeException::class];
        yield 'non UTC' => [['rows' => [['totalUsers' => '12']], 'timeZone' => 'Asia/Tokyo'], RuntimeException::class];
        yield 'missing metric' => [['rows' => [[]]], GoogleAnalyticsRequestFailedException::class];
        yield 'wrong date' => [['rows' => [['totalUsers' => '12', 'date' => '19990101']]], GoogleAnalyticsRequestFailedException::class];
    }

    /** @param array{rows: list<array<string, string>>, rowCount?: int, timeZone?: string} $aggregate
     * @param class-string<RuntimeException> $exception
     */
    #[DataProvider('invalidAggregations')]
    public function testRejectsInvalidAggregation(array $aggregate, string $exception): void
    {
        $service = $this->service([
            ['rows' => [
                ['countryId' => 'KR', 'region' => 'Gangwon', 'totalUsers' => '10'],
                ['countryId' => 'KR', 'region' => 'Gangwon-do', 'totalUsers' => '8'],
            ]],
            $aggregate,
        ]);
        $this->expectException($exception);
        $service->fetch('app', 'application_users', 'totalUsers', new UtcDate('2020-01-01'), 1);
    }

    /** @param list<array{rows: list<array<string, string>>, rowCount?: int, timeZone?: string}> $reports */
    private function service(array $reports): RegionalMetricsFetchService
    {
        config(['app.frontend_url' => 'https://example.test']);
        /** @var GoogleAnalyticsClientInterface&MockInterface $client */
        $client = Mockery::mock(GoogleAnalyticsClientInterface::class);
        $client->shouldReceive('runReport')->times(count($reports))->andReturnUsing(function (RunReportRequest $request) use ($reports): RunReportResponse {
            $report = $reports[count($this->requests)];
            $this->requests[] = $request;
            $rows = [];
            foreach ($report['rows'] as $values) {
                $rows[] = [
                    'dimensionValues' => array_map(static fn (string $dimension): array => ['value' => $values[$dimension] ?? ($dimension === 'date' ? str_replace('-', '', $request->day()) : '')], $request->dimensions()),
                    'metricValues' => array_map(static fn (string $metric): array => isset($values[$metric]) ? ['value' => $values[$metric]] : [], $request->metrics()),
                ];
            }

            return new RunReportResponse(new Response(200, [], json_encode([
                'dimensionHeaders' => array_map(static fn (string $name): array => ['name' => $name], $request->dimensions()),
                'metricHeaders' => array_map(static fn (string $name): array => ['name' => $name], $request->metrics()),
                'metadata' => ['timeZone' => $report['timeZone'] ?? 'UTC'],
                'rowCount' => $report['rowCount'] ?? count($rows),
                'rows' => $rows,
            ], JSON_THROW_ON_ERROR)), $request);
        });

        return new RegionalMetricsFetchService($client, new RegionNormalizer());
    }

    /** @return array<string, mixed> */
    private function body(RunReportRequest $request): array
    {
        $factory = new HttpFactory();

        /** @var array<string, mixed> */
        return json_decode((string) $request->toPsrRequest($factory->createRequest('GET', 'https://example.test'), $factory)->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function exact(string $field, string $value, bool $caseSensitive = true): array
    {
        return ['filter' => ['fieldName' => $field, 'stringFilter' => ['matchType' => 'EXACT', 'value' => $value, 'caseSensitive' => $caseSensitive]]];
    }
}
