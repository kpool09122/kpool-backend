<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Infrastructure\Repository;

use Application\Models\Analyze\Wiki\WikiDailyTraffic as TrafficModel;
use Application\Models\Analyze\Wiki\WikiDailyTrafficReport as ReportModel;
use LogicException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyTrafficReport;
use Source\Analyze\Wiki\Domain\Repository\WikiDailyTrafficReportRepositoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficReportIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

final readonly class WikiDailyTrafficReportRepository implements WikiDailyTrafficReportRepositoryInterface
{
    public function find(UtcDate $day, WikiTrafficDirection $direction): ?WikiDailyTrafficReport
    {
        $row = ReportModel::query()->where('day', (string) $day)->where('direction', $direction->value)->first();
        if ($row === null) {
            return null;
        }
        $snapshot = $row->collected_at === null ? null : $this->restoreSnapshot($day, $direction, $row);

        return new WikiDailyTrafficReport(
            new WikiDailyTrafficReportIdentifier($row->id),
            $day,
            $direction,
            $row->measured,
            $snapshot,
        );
    }

    private function restoreSnapshot(UtcDate $day, WikiTrafficDirection $direction, ReportModel $row): WikiDailyTrafficSnapshot
    {
        $traffic = [];
        $rows = TrafficModel::query()->where('report_id', $row->id)->orderBy('wiki_identifier')->get();
        foreach ($rows as $result) {
            $traffic[] = new WikiDailyTraffic(
                new WikiIdentifier($result->wiki_identifier),
                $result->breakdown,
                $result->quality,
            );
        }

        return new WikiDailyTrafficSnapshot(
            $day,
            $direction,
            $row->collected_at?->toDateTimeImmutable() ?? throw new LogicException('Confirmed traffic report has no timestamp.'),
            $traffic,
            $row->classification_version ?? throw new LogicException('Confirmed traffic report has no classification version.'),
            $row->schema_version ?? throw new LogicException('Confirmed traffic report has no schema version.'),
        );
    }

    public function save(WikiDailyTrafficReport $report): void
    {
        $day = (string) $report->day;
        $snapshot = $report->lastConfirmed();

        ReportModel::query()->upsert([[
            'id' => (string) $report->identifier,
            'day' => $day,
            'direction' => $report->direction->value,
            'measured' => $report->isMeasured(),
            'collected_at' => $snapshot?->collectedAt,
            'classification_version' => $snapshot?->classificationVersion,
            'schema_version' => $snapshot?->schemaVersion,
        ]], ['id'], ['measured', 'collected_at', 'classification_version', 'schema_version']);

        $this->saveTraffic($report->identifier, $snapshot);
    }

    private function saveTraffic(WikiDailyTrafficReportIdentifier $reportIdentifier, ?WikiDailyTrafficSnapshot $snapshot): void
    {
        TrafficModel::query()->where('report_id', (string) $reportIdentifier)->delete();
        foreach (array_chunk($snapshot->traffic ?? [], 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $traffic) {
                $row = new TrafficModel([
                    'report_id' => (string) $reportIdentifier,
                    'wiki_identifier' => (string) $traffic->wikiIdentifier,
                    'total' => $traffic->total(),
                    'breakdown' => $traffic->breakdown,
                    'quality' => $traffic->quality,
                    'status' => $traffic->isComplete() ? 'complete' : 'incomplete',
                ]);
                $rows[] = $row->getAttributes();
            }
            TrafficModel::query()->insert($rows);
        }
    }
}
