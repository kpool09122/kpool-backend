<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Infrastructure\Query;

use Application\Models\Analyze\Wiki\WikiDailyTraffic;
use Application\Models\Analyze\Wiki\WikiDailyTrafficReport;
use Application\Models\Wiki\Wiki;
use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Source\Analyze\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Analyze\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Analyze\Principal\Domain\ValueObject\Action;
use Source\Analyze\Principal\Domain\ValueObject\Resource;
use Source\Analyze\Shared\Domain\Exception\UnauthorizedException;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInputPort;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInterface;
use Source\Analyze\Wiki\Application\UseCase\Query\WikiTrafficReportReadModel;
use Source\Analyze\Wiki\Domain\ValueObject\TrafficBucket;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

/**
 * @phpstan-import-type DirectionData from WikiTrafficReportReadModel
 * @phpstan-import-type WikiLabel from WikiTrafficReportReadModel
 * @phpstan-import-type Bucket from WikiTrafficReportReadModel
 * @phpstan-import-type DirectionReport from WikiTrafficReportReadModel
 */
readonly class GetWikiTrafficReport implements GetWikiTrafficReportInterface
{
    public function __construct(private PrincipalRepositoryInterface $principalRepository, private PolicyEvaluatorInterface $policyEvaluator)
    {
    }

    /** @throws UnauthorizedException */
    public function process(GetWikiTrafficReportInputPort $input): WikiTrafficReportReadModel
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->policyEvaluator->evaluate($principal, Action::ANALYSIS_VIEW, new Resource())) {
            throw new UnauthorizedException();
        }

        $period = $input->period();
        $reports = WikiDailyTrafficReport::query()->where('day', '>=', (string) $period->start())->where('day', '<', (string) $period->endExclusive())->orderBy('day')->orderBy('direction')->get();
        $traffic = WikiDailyTraffic::query()->whereIn('report_id', $reports->modelKeys())->where('wiki_identifier', (string) $input->wikiIdentifier())->get()->keyBy('report_id');
        $directions = [];
        $identifiers = [(string) $input->wikiIdentifier()];
        foreach (WikiTrafficDirection::cases() as $direction) {
            $daily = $reports->where('direction', $direction->value)->keyBy('day');
            $days = [];
            /** @var array<string, Bucket> $buckets */
            $buckets = [];
            foreach ($period->days() as $day) {
                $report = $daily->get((string) $day);
                $row = $report === null ? null : $traffic->get($report->id);
                $hasSnapshot = $report?->collected_at !== null;
                $quality = $row->quality ?? [];
                if ($hasSnapshot && ! $report->measured) {
                    $quality[] = 'unmeasured';
                }
                if ($hasSnapshot && ($report->classification_version === null || $report->schema_version === null)) {
                    $quality[] = 'definition_missing';
                }
                $complete = $hasSnapshot && $report->measured && $quality === [] && ($row === null || $row->status === 'complete');
                if ($hasSnapshot && ! $complete && $quality === []) {
                    $quality[] = 'incomplete';
                }
                $days[] = [
                    'day' => (string) $day,
                    'availability' => $complete ? 'measured' : ($hasSnapshot ? 'incomplete' : 'not_collected'),
                    'denominator' => $hasSnapshot ? (string) ($row->total ?? 0) : null,
                    'quality' => $quality,
                    'updatedAt' => $report?->collected_at?->toISOString(),
                    'classificationVersion' => $report?->classification_version,
                    'schemaVersion' => $report?->schema_version,
                ];
                if (! $hasSnapshot) {
                    continue;
                }
                foreach ($row->breakdown ?? [] as $bucket) {
                    $key = $bucket['category'] . ':' . $bucket['counterpart'];
                    $buckets[$key] = ['category' => $bucket['category'], 'counterpart' => $bucket['counterpart'], 'count' => (string) BigInteger::of($buckets[$key]['count'] ?? '0')->plus($bucket['count'])];
                    if ($bucket['category'] === 'wiki') {
                        $identifiers[] = $bucket['counterpart'];
                    }
                }
            }
            $directions[$direction->value] = ['days' => $days, 'buckets' => array_values($buckets)];
        }
        // Only persisted public Wiki identifiers are resolved. Unknown/deleted labels never remove counts.
        $labels = $this->labels($identifiers);
        $identifier = (string) $input->wikiIdentifier();

        return new WikiTrafficReportReadModel((string) $period->start(), (string) $period->endInclusive(), $labels[$identifier] ?? ['wikiIdentifier' => $identifier, 'displayName' => null, 'language' => null], $this->direction($directions['inbound'], $labels), $this->direction($directions['outbound'], $labels));
    }

    /** @param list<string> $identifiers
     * @return array<string, WikiLabel>
     */
    private function labels(array $identifiers): array
    {
        // Counterparts also include non-UUID placeholders such as "unknown".
        $valid = array_values(array_filter(array_unique($identifiers), static fn (string $id): bool => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id) === 1));
        $labels = [];
        foreach ($valid as $identifier) {
            $labels[$identifier] = ['wikiIdentifier' => $identifier, 'displayName' => null, 'language' => null];
        }
        foreach (Wiki::query()->whereIn('id', $valid)->select(['id', 'resource_type', 'language'])
            ->with(['talentBasic:wiki_id,name', 'groupBasic:wiki_id,name', 'agencyBasic:wiki_id,name', 'songBasic:wiki_id,name'])->get() as $wiki) {
            $name = match ($wiki->resource_type) {
                'talent' => $wiki->talentBasic?->name,
                'group' => $wiki->groupBasic?->name,
                'agency' => $wiki->agencyBasic?->name,
                'song' => $wiki->songBasic?->name,
                default => null,
            };
            $labels[$wiki->id] = ['wikiIdentifier' => $wiki->id, 'displayName' => $name, 'language' => $wiki->language];
        }

        return $labels;
    }

    /** @param array<string, WikiLabel> $wikiLabels
     * @param DirectionData $data
     * @return DirectionReport
     */
    private function direction(array $data, array $wikiLabels): array
    {
        $total = BigInteger::zero();
        $known = false;
        $complete = true;
        $quality = [];
        $timestamps = [];
        $versions = [];
        $schemas = [];
        foreach ($data['days'] as $day) {
            if ($day['denominator'] !== null) {
                $known = true;
                $total = $total->plus($day['denominator']);
            }
            $complete = $complete && $day['availability'] === 'measured' && $day['quality'] === [];
            $quality = array_merge($quality, $day['quality']);
            if ($day['availability'] === 'not_collected') {
                $quality[] = 'not_collected';
            }
            if ($day['updatedAt'] !== null) {
                $timestamps[] = $day['updatedAt'];
            }
            if ($day['classificationVersion'] !== null) {
                $versions[] = $day['classificationVersion'];
            }
            if ($day['schemaVersion'] !== null) {
                $schemas[] = $day['schemaVersion'];
            }
        }
        if (count(array_unique($versions)) > 1 || count(array_unique($schemas)) > 1) {
            $complete = false;
            $quality[] = 'definition_mismatch';
        }
        $quality = array_values(array_unique($quality));
        sort($quality);
        $categories = [];
        foreach (TrafficBucket::CATEGORIES as $category) {
            $count = BigInteger::zero();
            $details = [];
            foreach ($data['buckets'] as $bucket) {
                if ($bucket['category'] !== $category) {
                    continue;
                }
                $count = $count->plus($bucket['count']);
                if ($category === 'wiki' || $category === 'external_other') {
                    $details[] = [
                        'counterpart' => $bucket['counterpart'],
                        'wiki' => $category === 'wiki' ? ($wikiLabels[$bucket['counterpart']] ?? null) : null,
                        'domain' => $category === 'external_other' && $bucket['counterpart'] !== '' ? $bucket['counterpart'] : null,
                        'count' => $bucket['count'],
                        'percentage' => $this->percentage($bucket['count'], $total, $complete),
                    ];
                }
            }
            usort($details, static fn (array $left, array $right): int => BigInteger::of($right['count'])->compareTo($left['count']) ?: strcmp($left['counterpart'], $right['counterpart']));
            $categories[] = ['category' => $category, 'count' => (string) $count, 'percentage' => $this->percentage((string) $count, $total, $complete), 'breakdown' => $details];
        }

        return [
            'denominator' => $known ? (string) $total : null,
            'availability' => $complete ? 'measured' : ($known ? 'incomplete' : 'not_collected'),
            'quality' => $quality,
            'updatedAt' => $timestamps === [] ? null : max($timestamps),
            'categories' => $categories,
            'days' => $data['days'],
        ];
    }

    private function percentage(string $count, BigInteger $total, bool $complete): ?string
    {
        if (! $complete || $total->isZero()) {
            return null;
        }

        return (string) BigRational::of($count)->multipliedBy(100)->dividedBy($total)->toScale(1, RoundingMode::HalfUp);
    }
}
