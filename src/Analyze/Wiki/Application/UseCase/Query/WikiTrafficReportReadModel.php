<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Query;

/**
 * @phpstan-type WikiLabel array{wikiIdentifier: string, displayName: ?string, language: ?string}
 * @phpstan-type TrafficDay array{day: string, availability: 'measured'|'not_collected'|'incomplete', denominator: ?string, quality: list<string>, updatedAt: ?string, classificationVersion: ?string, schemaVersion: ?string}
 * @phpstan-type Bucket array{category: string, counterpart: string, count: string}
 * @phpstan-type DirectionData array{days: list<TrafficDay>, buckets: list<Bucket>}
 * @phpstan-type Detail array{counterpart: string, wiki: ?WikiLabel, domain: ?string, count: string, percentage: ?string}
 * @phpstan-type Category array{category: string, count: string, percentage: ?string, breakdown: list<Detail>}
 * @phpstan-type DirectionReport array{denominator: ?string, availability: 'measured'|'not_collected'|'incomplete', quality: list<string>, updatedAt: ?string, categories: list<Category>, days: list<TrafficDay>}
 * @phpstan-type TrafficReport array{from: string, to: string, wiki: WikiLabel, inbound: DirectionReport, outbound: DirectionReport}
 */
readonly class WikiTrafficReportReadModel
{
    /**
     * @param WikiLabel $wiki
     * @param DirectionReport $inbound
     * @param DirectionReport $outbound
     */
    public function __construct(
        private string $from,
        private string $to,
        private array $wiki,
        private array $inbound,
        private array $outbound,
    ) {
    }

    /** @return TrafficReport */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'wiki' => $this->wiki,
            'inbound' => $this->inbound,
            'outbound' => $this->outbound,
        ];
    }
}
