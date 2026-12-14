<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Infrastructure\Service;

use Application\Http\Client\GoogleAnalyticsClient\Exceptions\GoogleAnalyticsRequestFailedException;
use Application\Http\Client\GoogleAnalyticsClient\GoogleAnalyticsClientInterface;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\AnalyticsReportRow;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\FilterExpression;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportRequest;
use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Shared\Infrastructure\Service\UtcDailyReportTimeZone;
use Source\Analyze\Wiki\Application\Exception\IncompleteDailyMetricsException;
use Source\Analyze\Wiki\Application\Service\DailyTrafficFetchServiceInterface;
use Source\Analyze\Wiki\Domain\Service\TrafficClassifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

final readonly class DailyTrafficFetchService implements DailyTrafficFetchServiceInterface
{
    // Eight dimensions per report, below Data API's nine-dimension limit.
    public const array INBOUND = ['date', 'customEvent:wiki_id', 'pageReferrer', 'customEvent:referrer_wiki_id', 'customEvent:entry_utm_source', 'customEvent:entry_utm_medium', 'customEvent:referrer_host', 'customEvent:analytics_schema_version'];
    public const array OUTBOUND = ['date', 'customEvent:wiki_id', 'customEvent:link_type', 'customEvent:link_path', 'customEvent:link_host', 'customEvent:target_wiki_id', 'customEvent:analytics_schema_version'];

    public function __construct(private GoogleAnalyticsClientInterface $googleAnalyticsClient)
    {
    }

    /** @return list<WikiDailyTraffic> */
    public function fetch(UtcDate $day, DateTimeImmutable $now, int $maxPages, WikiTrafficDirection $direction): array
    {
        if ($maxPages < 1 || $day->next()->instant() > $now) {
            throw new IncompleteDailyMetricsException('Traffic needs a completed UTC day and positive page limit.');
        }
        $frontend = config('app.frontend_url');
        if (! is_string($frontend)) {
            throw new IncompleteDailyMetricsException('Frontend origin is not configured.');
        }

        try {
            $classifier = new TrafficClassifier($frontend);
        } catch (InvalidArgumentException $exception) {
            throw new IncompleteDailyMetricsException('Invalid frontend origin.', $exception);
        }
        $host = parse_url($frontend, PHP_URL_HOST);
        if (! is_string($host)) {
            throw new IncompleteDailyMetricsException('Frontend host is not configured.');
        }
        $dimensions = match ($direction) {
            WikiTrafficDirection::Inbound => self::INBOUND,
            WikiTrafficDirection::Outbound => self::OUTBOUND,
        };

        try {
            return $this->fetchDirection($day, $maxPages, $direction, $dimensions, $classifier, $host);
        } catch (GoogleAnalyticsRequestFailedException|JsonException|InvalidArgumentException $exception) {
            throw new IncompleteDailyMetricsException('Wiki traffic could not be acquired.', $exception);
        }
    }

    /** @param list<string> $dimensions
     * @return list<WikiDailyTraffic>
     */
    private function fetchDirection(UtcDate $day, int $maxPages, WikiTrafficDirection $direction, array $dimensions, TrafficClassifier $classifier, string $host): array
    {
        $filter = FilterExpression::all(
            FilterExpression::exact('hostName', $host),
            FilterExpression::fullRegexp('pagePath', '^/((ja|en|ko)/wiki|wiki/(ja|en|ko))/[^/]+/?$'),
            FilterExpression::negate(FilterExpression::fullRegexp('pagePath', '^/wiki/(ja|en|ko)/edit/?$')),
            FilterExpression::exact('eventName', $direction === WikiTrafficDirection::Inbound ? 'page_view' : 'wiki_link_click'),
        );
        $request = new RunReportRequest((string) $day, ['eventCount'], $dimensions, $filter);
        $this->googleAnalyticsClient->assertCompatible($request);
        $offset = 0;
        $expected = null;
        $seen = [];
        $counts = [];
        $quality = [];
        $complete = false;
        for ($page = 0; $page < $maxPages; $page++) {
            $response = $this->googleAnalyticsClient->runReport(new RunReportRequest((string) $day, ['eventCount'], $dimensions, $filter, $offset));
            if (! UtcDailyReportTimeZone::matches($response->params()->timeZone(), $day) || ($expected !== null && $expected !== $response->rowCount())) {
                throw new IncompleteDailyMetricsException('Traffic needs stable complete UTC reports.');
            }
            $expected = $response->rowCount();
            foreach ($response->rows() as $row) {
                $key = json_encode(array_map($row->dimension(...), $dimensions), JSON_THROW_ON_ERROR);
                if (isset($seen[$key]) || $row->dimension('customEvent:analytics_schema_version') !== '2') {
                    throw new IncompleteDailyMetricsException('Duplicate traffic rows or unconfirmed event schema.');
                }
                $seen[$key] = true;
                $wiki = TrafficClassifier::identifier($row->dimension('customEvent:wiki_id'));
                if ($wiki === '') {
                    throw new IncompleteDailyMetricsException('Traffic Wiki attribution is missing.');
                }
                $count = $this->count($row);
                $bucket = $direction === WikiTrafficDirection::Inbound
                    ? $classifier->inbound($row->dimension('pageReferrer'), $row->dimension('customEvent:referrer_wiki_id'), $row->dimension('customEvent:entry_utm_source'), $row->dimension('customEvent:entry_utm_medium'), $row->dimension('customEvent:referrer_host'))
                    : $classifier->outbound($row->dimension('customEvent:link_type'), $row->dimension('customEvent:link_path'), $row->dimension('customEvent:link_host'), $row->dimension('customEvent:target_wiki_id'));
                if ($bucket === null) {
                    // Count loss is explicit quality, never silently a complete distribution.
                    $quality[$wiki]['invalid_link'] = true;
                    $counts[$wiki] ??= [];

                    continue;
                }
                $bucketKey = $bucket->category . ':' . $bucket->counterpart;
                $old = $counts[$wiki][$bucketKey]['count'] ?? 0;
                if ($count > PHP_INT_MAX - $old) {
                    throw new IncompleteDailyMetricsException('Traffic count overflow.');
                }
                $counts[$wiki][$bucketKey] = ['category' => $bucket->category, 'counterpart' => $bucket->counterpart, 'count' => $old + $count];
            }
            $offset += count($response->rows());
            if ($offset === $expected) {
                $complete = true;

                break;
            }
            if ($response->rows() === []) {
                throw new IncompleteDailyMetricsException('Traffic pagination ended early.');
            }
        }
        if (! $complete) {
            throw new IncompleteDailyMetricsException('Traffic page limit exceeded.');
        }
        $snapshots = [];
        foreach ($counts as $wiki => $breakdown) {
            ksort($breakdown);
            $snapshots[] = new WikiDailyTraffic(new WikiIdentifier($wiki), array_values($breakdown), array_keys($quality[$wiki] ?? []));
        }

        return $snapshots;
    }

    private function count(AnalyticsReportRow $row): int
    {
        $value = $row->metric('eventCount');
        if (! ctype_digit($value) || strlen($value) > strlen((string) PHP_INT_MAX) || (strlen($value) === strlen((string) PHP_INT_MAX) && strcmp($value, (string) PHP_INT_MAX) > 0)) {
            throw new IncompleteDailyMetricsException('Invalid traffic count.');
        }

        return (int) $value;
    }
}
