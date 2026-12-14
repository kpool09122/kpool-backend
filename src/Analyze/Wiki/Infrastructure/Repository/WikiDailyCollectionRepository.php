<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Infrastructure\Repository;

use Application\Models\Analyze\Wiki\WikiDailyCollection as CollectionModel;
use Application\Models\Analyze\Wiki\WikiDailyTraffic as TrafficModel;
use LogicException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyCollection;
use Source\Analyze\Wiki\Domain\Repository\WikiDailyCollectionRepositoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionStatus;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

final readonly class WikiDailyCollectionRepository implements WikiDailyCollectionRepositoryInterface
{
    public function find(UtcDate $day, WikiDailyDataset $dataset): ?WikiDailyCollection
    {
        $row = CollectionModel::query()->where('day', (string) $day)->where('dataset', $dataset->value)->first();
        if ($row === null) {
            return null;
        }
        $collectedAt = $row->collected_at?->toDateTimeImmutable();
        $snapshot = $dataset === WikiDailyDataset::Summary || $collectedAt === null
            ? null
            : $this->restoreSnapshot($day, WikiTrafficDirection::from($dataset->value), $row);

        return new WikiDailyCollection(
            new WikiDailyCollectionIdentifier($row->id),
            $day,
            $dataset,
            WikiDailyCollectionStatus::from($row->status),
            $collectedAt,
            $snapshot,
        );
    }

    private function restoreSnapshot(UtcDate $day, WikiTrafficDirection $direction, CollectionModel $row): WikiDailyTrafficSnapshot
    {
        $traffic = [];
        $rows = TrafficModel::query()->where('collection_id', $row->id)->orderBy('wiki_identifier')->get();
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
            $row->collected_at?->toDateTimeImmutable() ?? throw new LogicException('Collected traffic has no timestamp.'),
            $traffic,
            $row->classification_version ?? throw new LogicException('Collected traffic has no classification version.'),
            $row->schema_version ?? throw new LogicException('Collected traffic has no schema version.'),
        );
    }

    public function save(WikiDailyCollection $collection): void
    {
        $day = (string) $collection->day;
        $dataset = $collection->dataset->value;
        $snapshot = $collection->lastConfirmed();

        CollectionModel::query()->upsert([[
            'id' => (string) $collection->identifier,
            'day' => $day,
            'dataset' => $dataset,
            'status' => $collection->status()->value,
            'collected_at' => $collection->lastCollectedAt(),
            'classification_version' => $snapshot?->classificationVersion,
            'schema_version' => $snapshot?->schemaVersion,
        ]], ['id'], ['status', 'collected_at', 'classification_version', 'schema_version']);

        if ($collection->dataset !== WikiDailyDataset::Summary) {
            $this->saveTraffic($collection->identifier, $snapshot);
        }
    }

    private function saveTraffic(WikiDailyCollectionIdentifier $collectionIdentifier, ?WikiDailyTrafficSnapshot $snapshot): void
    {
        TrafficModel::query()->where('collection_id', (string) $collectionIdentifier)->delete();
        foreach (array_chunk($snapshot->traffic ?? [], 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $traffic) {
                $row = new TrafficModel([
                    'collection_id' => (string) $collectionIdentifier,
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
