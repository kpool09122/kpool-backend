<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Entity;

use DateTimeImmutable;
use InvalidArgumentException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionStatus;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;

final class WikiDailyCollection
{
    public function __construct(
        public readonly WikiDailyCollectionIdentifier $identifier,
        public readonly UtcDate $day,
        public readonly WikiDailyDataset $dataset,
        private WikiDailyCollectionStatus $status = WikiDailyCollectionStatus::NotCollected,
        private ?DateTimeImmutable $lastCollectedAt = null,
        private ?WikiDailyTrafficSnapshot $lastConfirmed = null,
    ) {
        if ($status === WikiDailyCollectionStatus::Measured && $lastCollectedAt === null) {
            throw new InvalidArgumentException('A measured collection requires a collection timestamp.');
        }
        if ($lastConfirmed !== null) {
            $this->assertTrafficScope($lastConfirmed);
            if ($lastConfirmed->collectedAt != $lastCollectedAt) {
                throw new InvalidArgumentException('Traffic snapshot and collection timestamps must match.');
            }
        } elseif ($dataset !== WikiDailyDataset::Summary && $lastCollectedAt !== null) {
            throw new InvalidArgumentException('A confirmed traffic collection requires a snapshot.');
        }
    }

    public function recordSummary(DateTimeImmutable $collectedAt): void
    {
        if ($this->dataset !== WikiDailyDataset::Summary) {
            throw new InvalidArgumentException('This collection is for traffic.');
        }
        $this->status = WikiDailyCollectionStatus::Measured;
        $this->lastCollectedAt = $collectedAt;
    }

    public function recordTraffic(WikiDailyTrafficSnapshot $snapshot): void
    {
        $this->assertTrafficScope($snapshot);
        $this->status = WikiDailyCollectionStatus::Measured;
        $this->lastCollectedAt = $snapshot->collectedAt;
        $this->lastConfirmed = $snapshot;
    }

    public function markMissing(): void
    {
        $this->status = WikiDailyCollectionStatus::Missing;
    }

    public function markUnmeasured(): void
    {
        $this->status = WikiDailyCollectionStatus::NotCollected;
    }

    public function status(): WikiDailyCollectionStatus
    {
        return $this->status;
    }

    public function lastCollectedAt(): ?DateTimeImmutable
    {
        return $this->lastCollectedAt;
    }

    public function current(): ?WikiDailyTrafficSnapshot
    {
        return $this->status === WikiDailyCollectionStatus::Measured ? $this->lastConfirmed : null;
    }

    public function lastConfirmed(): ?WikiDailyTrafficSnapshot
    {
        return $this->lastConfirmed;
    }

    private function assertTrafficScope(WikiDailyTrafficSnapshot $snapshot): void
    {
        if ((string) $this->day !== (string) $snapshot->day || $this->dataset->value !== $snapshot->direction->value) {
            throw new InvalidArgumentException('Traffic snapshot must match the collection day and dataset.');
        }
    }
}
