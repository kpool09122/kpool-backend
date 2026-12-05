<?php

declare(strict_types=1);

namespace Source\Analyze\Shared\Infrastructure\Service;

use Application\Http\Client\GoogleAnalyticsClient\GoogleAnalyticsClientInterface;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\AnalyticsReportRow;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\FilterExpression;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportRequest;
use RuntimeException;
use Source\Analyze\Shared\Application\Service\RegionNormalizerInterface;
use Source\Analyze\Shared\Domain\ValueObject\RegionalMetricObservation;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Shared\Domain\ValueObject\CountryCode;
use Source\Shared\Domain\ValueObject\Language;
use Source\Shared\Domain\ValueObject\TranslationSetIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Throwable;

/** Shared GA4 regional acquisition only; publication belongs to the importing use case. */
readonly class RegionalMetricsFetchService
{
    public function __construct(
        private GoogleAnalyticsClientInterface $googleAnalyticsClient,
        private RegionNormalizerInterface $regionNormalizer,
    ) {
    }

    /** @return list<RegionalMetricObservation>
     * @throws Throwable
     */
    public function fetch(string $context, string $metric, string $gaMetric, UtcDate $day, int $maxPages): array
    {
        $url = config('app.frontend_url');
        $host = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false ? parse_url($url, PHP_URL_HOST) : null;
        if (! is_string($host) || $host === '' || $maxPages < 1) {
            throw new RuntimeException('Invalid regional import configuration.');
        }
        $filters = [FilterExpression::exact('hostName', $host)];
        $dimensions = ['date', 'countryId', 'region'];
        if ($context === 'wiki') {
            array_push($dimensions, 'customEvent:wiki_id', 'customEvent:wiki_translation_set_id', 'customEvent:wiki_language');
            $filters[] = FilterExpression::fullRegexp('pagePath', '^/((ja|en|ko)/wiki|wiki/(ja|en|ko))/[^/]+/?$');
            $filters[] = FilterExpression::negate(FilterExpression::fullRegexp('pagePath', '^/wiki/(ja|en|ko)/edit/?$'));
            $filters[] = FilterExpression::negate(FilterExpression::inList('customEvent:wiki_id', ['', '(not set)']));
            if ($metric !== 'engagement_seconds') {
                $filters[] = FilterExpression::exact('eventName', 'page_view');
            }
        }
        $metrics = $metric === 'engagement_seconds' ? [$gaMetric, 'totalUsers'] : [$gaMetric];
        $offset = 0;
        $expected = null;
        $groups = [];
        for ($page = 0; $page < $maxPages; $page++) {
            $response = $this->googleAnalyticsClient->runReport(new RunReportRequest((string) $day, $metrics, $dimensions, FilterExpression::all(...$filters), $offset));
            if (! UtcDailyReportTimeZone::matches($response->params()->timeZone(), $day) || ($expected !== null && $expected !== $response->rowCount())) {
                throw new RuntimeException('Regional metrics require a complete stable UTC report.');
            }
            $expected = $response->rowCount();
            foreach ($response->rows() as $observation) {
                $rawCountry = $observation->dimension('countryId');
                $country = in_array($rawCountry, ['', '(not set)', 'ZZ'], true) ? null : CountryCode::from($rawCountry);
                $rawRegion = $observation->dimension('region');
                $region = $country === null ? null : $this->regionNormalizer->normalize($country, $rawRegion);
                $quality = $region === null ? [in_array($rawRegion, ['', '(not set)'], true) ? 'region_unknown' : 'region_unmapped'] : [];
                $row = new RegionalMetricObservation(
                    $country->value ?? '',
                    $region !== null ? (string) $region : '',
                    $metric,
                    $observation->metric($gaMetric),
                    $this->denominator($observation, $metric),
                    $quality,
                    $context === 'wiki' ? (string) new WikiIdentifier($observation->dimension('customEvent:wiki_id')) : '',
                    $context === 'wiki' ? (string) new TranslationSetIdentifier($observation->dimension('customEvent:wiki_translation_set_id')) : '',
                    $context === 'wiki' ? Language::from($observation->dimension('customEvent:wiki_language'))->value : '',
                );
                $key = implode("\0", [$row->country, $row->region, $row->wikiIdentifier, $row->language]);
                $groups[$key] ??= new RegionalMetricGroup($row);
                $groups[$key]->add($row, $rawCountry, $rawRegion);
            }
            $offset += count($response->rows());
            if ($offset === $expected) {
                return array_map(fn (RegionalMetricGroup $group): RegionalMetricObservation => $this->resolve($group, $day, $metric, $gaMetric, $metrics, $filters), array_values($groups));
            }
            if ($offset > $expected || $response->rows() === []) {
                throw new RuntimeException('Incomplete regional report pagination.');
            }
        }

        throw new RuntimeException('Regional report page limit exceeded.');
    }

    /** @param non-empty-list<string> $metrics
     * @param list<FilterExpression> $filters
     */
    private function resolve(RegionalMetricGroup $group, UtcDate $day, string $metric, string $gaMetric, array $metrics, array $filters): RegionalMetricObservation
    {
        if (! $group->requiresAggregation()) {
            return $group->observation();
        }
        // Filter the source geographies together, without grouping by them, so GA4
        // deduplicates users across aliases and unknown/unmapped region names.
        $response = $this->googleAnalyticsClient->runReport(new RunReportRequest(
            (string) $day,
            $metrics,
            ['date'],
            FilterExpression::all(...[...$filters, $group->filter()]),
        ));
        if (! UtcDailyReportTimeZone::matches($response->params()->timeZone(), $day) || $response->rowCount() !== 1 || count($response->rows()) !== 1) {
            throw new RuntimeException('Regional aggregation requires one complete UTC measurement.');
        }
        $row = $response->rows()[0];

        return $group->aggregatedObservation($row->metric($gaMetric), $this->denominator($row, $metric));
    }

    private function denominator(AnalyticsReportRow $row, string $metric): ?int
    {
        if ($metric !== 'engagement_seconds') {
            return null;
        }
        $samples = $row->metric('totalUsers');
        if (! ctype_digit($samples) || strlen($samples) > 18) {
            throw new RuntimeException('Invalid regional engagement denominator.');
        }

        return (int) $samples;
    }
}
