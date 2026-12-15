<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Entity;

use InvalidArgumentException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficReportIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

final class WikiDailyTrafficReport
{
    public function __construct(
        public readonly WikiDailyTrafficReportIdentifier $identifier,
        public readonly UtcDate $day,
        public readonly WikiTrafficDirection $direction,
        private bool $measured = false,
        private ?WikiDailyTrafficSnapshot $lastConfirmed = null,
    ) {
        if ($measured && $lastConfirmed === null) {
            throw new InvalidArgumentException('A measured report requires a snapshot.');
        }
        if ($lastConfirmed !== null) {
            $this->assertTrafficScope($lastConfirmed);
        }
    }

    public function recordSnapshot(WikiDailyTrafficSnapshot $snapshot): void
    {
        $this->assertTrafficScope($snapshot);
        $this->measured = true;
        $this->lastConfirmed = $snapshot;
    }

    public function markUnmeasured(): void
    {
        $this->measured = false;
    }

    public function isMeasured(): bool
    {
        return $this->measured;
    }

    public function current(): ?WikiDailyTrafficSnapshot
    {
        return $this->measured ? $this->lastConfirmed : null;
    }

    public function lastConfirmed(): ?WikiDailyTrafficSnapshot
    {
        return $this->lastConfirmed;
    }

    private function assertTrafficScope(WikiDailyTrafficSnapshot $snapshot): void
    {
        if ((string) $this->day !== (string) $snapshot->day || $this->direction !== $snapshot->direction) {
            throw new InvalidArgumentException('Traffic snapshot must match the report day and direction.');
        }
    }
}
