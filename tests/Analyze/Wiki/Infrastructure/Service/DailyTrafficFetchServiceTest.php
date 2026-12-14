<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Infrastructure\Service;

use Application\Http\Client\GoogleAnalyticsClient\Exceptions\GoogleAnalyticsRequestFailedException;
use Application\Http\Client\GoogleAnalyticsClient\GoogleAnalyticsClientInterface;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportRequest;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportResponse;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Shared\Infrastructure\Client\MockGoogleAnalyticsClient;
use Source\Analyze\Wiki\Application\Exception\IncompleteDailyMetricsException;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Analyze\Wiki\Infrastructure\Service\DailyTrafficFetchService;
use Tests\TestCase;

class DailyTrafficFetchServiceTest extends TestCase
{
    public function testCompletePaginationSeparatesViewsAndClicksAndUsesOnlyRequiredFields(): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $client = $this->client();
        $client->shouldReceive('assertCompatible')->twice()->withArgs(static fn (RunReportRequest $r): bool => count($r->dimensions()) <= 9 && $r->metrics() === ['eventCount']);
        $client->shouldReceive('runReport')->times(3)->andReturnUsing(function (RunReportRequest $request): RunReportResponse {
            if ($request->dimensions() === DailyTrafficFetchService::INBOUND) {
                return $this->response($request, ['pageReferrer' => $request->offset() === 0 ? 'https://google.com/' : '(not set)'], 2);
            }

            return $this->response($request, ['customEvent:link_type' => 'external', 'customEvent:link_path' => '/page', 'customEvent:link_host' => 'example.org'], 1, '7');
        });
        $service = new DailyTrafficFetchService($client);
        $day = new UtcDate('2020-01-01');
        $now = new DateTimeImmutable('2020-01-05T00:00:00Z');
        $inbound = $service->fetch($day, $now, 2, WikiTrafficDirection::Inbound);
        $outbound = $service->fetch($day, $now, 2, WikiTrafficDirection::Outbound);
        self::assertCount(1, $inbound);
        self::assertCount(1, $outbound);
        self::assertSame(10, $inbound[0]->total());
        self::assertSame(['direct_unknown', 'search_google'], array_column($inbound[0]->breakdown, 'category'));
        self::assertSame(7, $outbound[0]->total());
        self::assertSame('example.org', $outbound[0]->breakdown[0]['counterpart']);
        self::assertSame([], $inbound[0]->quality);
    }

    public function testInvalidClickIsIncompleteRatherThanACompleteZero(): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $client = $this->client();
        $client->shouldReceive('assertCompatible')->once();
        $client->shouldReceive('runReport')->once()->andReturnUsing(fn (RunReportRequest $r): RunReportResponse => $this->response($r, ['customEvent:link_type' => 'external', 'customEvent:link_path' => 'javascript:alert(1)', 'customEvent:link_host' => 'example.org']));
        $rows = (new DailyTrafficFetchService($client))->fetch(new UtcDate('2020-01-01'), new DateTimeImmutable('2020-01-05T00:00:00Z'), 2, WikiTrafficDirection::Outbound);
        self::assertSame(['invalid_link'], $rows[0]->quality);
        self::assertSame(0, $rows[0]->total());
    }

    /** @return list<array{string}> */
    public static function failures(): array
    {
        return [['timezone'], ['changing_total'], ['early_end'], ['duplicate'], ['legacy'], ['missing_wiki'], ['threshold'], ['other'], ['wrong_date'], ['overflow'], ['page_limit']];
    }

    #[DataProvider('failures')]
    public function testIncompleteAcquisitionNeverReturnsAPartialSnapshot(string $failure): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $client = $this->client();
        $client->shouldReceive('assertCompatible')->atLeast()->once();
        $client->shouldReceive('runReport')->andReturnUsing(function (RunReportRequest $request) use ($failure): RunReportResponse {
            $overrides = match ($failure) {
                'legacy' => ['customEvent:analytics_schema_version' => '(not set)'],
                'missing_wiki' => ['customEvent:wiki_id' => '(not set)'],
                'other' => ['pageReferrer' => '(other)'],
                'wrong_date' => ['date' => '20200102'],
                default => [],
            };
            $total = in_array($failure, ['changing_total', 'early_end', 'duplicate', 'page_limit'], true) ? 2 : 1;
            if ($failure === 'changing_total' && $request->offset() > 0) {
                $total = 3;
            }

            return $this->response($request, $overrides, $total, $failure === 'overflow' ? '9999999999999999999999' : '5', $failure === 'timezone' ? ['timeZone' => 'Asia/Tokyo'] : ($failure === 'threshold' ? ['timeZone' => 'UTC', 'subjectToThresholding' => true] : ['timeZone' => 'UTC']), $failure === 'early_end' && $request->offset() > 0);
        });
        $this->expectException(IncompleteDailyMetricsException::class);
        (new DailyTrafficFetchService($client))->fetch(new UtcDate('2020-01-01'), new DateTimeImmutable('2020-01-05T00:00:00Z'), $failure === 'page_limit' ? 1 : 2, WikiTrafficDirection::Inbound);
    }

    public function testACompleteEmptyReportReturnsNoMeasurements(): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $client = $this->client();
        $client->shouldReceive('assertCompatible')->once();
        $client->shouldReceive('runReport')->once()->andReturnUsing(fn (RunReportRequest $r): RunReportResponse => $this->response($r, [], 0, empty: true));
        self::assertSame([], (new DailyTrafficFetchService($client))->fetch(new UtcDate('2020-01-01'), new DateTimeImmutable('2020-01-05T00:00:00Z'), 2, WikiTrafficDirection::Outbound));
    }

    public function testUtcDayMustBeComplete(): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $client = $this->client();
        $client->shouldNotReceive('runReport');
        $this->expectException(IncompleteDailyMetricsException::class);
        (new DailyTrafficFetchService($client))->fetch(new UtcDate('2020-01-01'), new DateTimeImmutable('2020-01-01T23:59:59Z'), 2, WikiTrafficDirection::Inbound);
    }

    public function testLocalMockSuppliesTheV2ContractWithoutClaimingRealGaVerification(): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $rows = (new DailyTrafficFetchService(new MockGoogleAnalyticsClient()))->fetch(new UtcDate('2020-01-01'), new DateTimeImmutable('2020-01-02T00:00:00Z'), 2, WikiTrafficDirection::Inbound);
        self::assertCount(1, $rows);
        self::assertGreaterThan(0, $rows[0]->total());
    }

    public function testIncompatibleDimensionsAreReportedAsAnAcquisitionFailure(): void
    {
        config(['app.frontend_url' => 'https://k-pool.com']);
        $client = $this->client();
        $client->shouldReceive('assertCompatible')->once()->andThrow(new GoogleAnalyticsRequestFailedException());
        $client->shouldNotReceive('runReport');

        $this->expectException(IncompleteDailyMetricsException::class);
        (new DailyTrafficFetchService($client))->fetch(new UtcDate('2020-01-01'), new DateTimeImmutable('2020-01-02T00:00:00Z'), 2, WikiTrafficDirection::Outbound);
    }

    /** @return GoogleAnalyticsClientInterface&MockInterface */
    private function client(): GoogleAnalyticsClientInterface
    {
        /** @var GoogleAnalyticsClientInterface&MockInterface $client */
        $client = Mockery::mock(GoogleAnalyticsClientInterface::class);

        return $client;
    }

    /** @param array<string, string> $overrides
     * @param array<string, mixed> $metadata
     */
    private function response(RunReportRequest $request, array $overrides = [], int $total = 1, string $count = '5', array $metadata = ['timeZone' => 'UTC'], bool $empty = false): RunReportResponse
    {
        $dimensions = array_map(static fn (string $name): array => ['value' => $overrides[$name] ?? match ($name) {
            'date' => '20200101', 'customEvent:wiki_id' => MockGoogleAnalyticsClient::WIKI_IDENTIFIER, 'customEvent:analytics_schema_version' => '2', default => '(not set)',
        }], $request->dimensions());
        $data = ['dimensionHeaders' => array_map(static fn (string $name): array => ['name' => $name], $request->dimensions()), 'metricHeaders' => [['name' => 'eventCount']], 'metadata' => $metadata, 'rowCount' => $total, 'rows' => $empty ? [] : [['dimensionValues' => $dimensions, 'metricValues' => [['value' => $count]]]]];

        return new RunReportResponse(new Response(200, [], json_encode($data, JSON_THROW_ON_ERROR)), $request);
    }
}
