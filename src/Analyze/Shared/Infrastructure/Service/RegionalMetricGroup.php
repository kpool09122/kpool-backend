<?php

declare(strict_types=1);

namespace Source\Analyze\Shared\Infrastructure\Service;

use Application\Http\Client\GoogleAnalyticsClient\RunReport\FilterExpression;
use RuntimeException;
use Source\Analyze\Shared\Domain\ValueObject\RegionalMetricObservation;

/** Source geographies that share one published regional measurement. */
final class RegionalMetricGroup
{
    /** @var array<string, FilterExpression> */
    private array $sources = [];

    /** @var list<string> */
    private array $quality = [];

    public function __construct(private readonly RegionalMetricObservation $observation)
    {
    }

    public function add(RegionalMetricObservation $observation, string $country, string $region): void
    {
        if ($observation->translationSetIdentifier !== $this->observation->translationSetIdentifier) {
            throw new RuntimeException('Conflicting regional Wiki translation sets.');
        }
        $key = $country . "\0" . $region;
        if (isset($this->sources[$key])) {
            throw new RuntimeException('Duplicate source regional attribution.');
        }
        $this->sources[$key] = FilterExpression::all(
            FilterExpression::exact('countryId', $country, true),
            FilterExpression::exact('region', $region, true),
        );
        $this->quality = array_values(array_unique([...$this->quality, ...$observation->quality]));
    }

    public function requiresAggregation(): bool
    {
        return count($this->sources) > 1;
    }

    public function observation(): RegionalMetricObservation
    {
        return $this->observation;
    }

    public function filter(): FilterExpression
    {
        $filters = [FilterExpression::any(...array_values($this->sources))];
        if ($this->observation->wikiIdentifier !== '') {
            $filters[] = FilterExpression::exact('customEvent:wiki_id', $this->observation->wikiIdentifier, true);
            $filters[] = FilterExpression::exact('customEvent:wiki_translation_set_id', $this->observation->translationSetIdentifier, true);
            $filters[] = FilterExpression::exact('customEvent:wiki_language', $this->observation->language, true);
        }

        return FilterExpression::all(...$filters);
    }

    public function aggregatedObservation(string $value, ?int $denominator): RegionalMetricObservation
    {
        return new RegionalMetricObservation(
            $this->observation->country,
            $this->observation->region,
            $this->observation->metric,
            $value,
            $denominator,
            $this->quality,
            $this->observation->wikiIdentifier,
            $this->observation->translationSetIdentifier,
            $this->observation->language,
        );
    }
}
