<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use LogicException;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Throwable;

class ImportWikiDailySummaryOutput implements ImportWikiDailySummaryOutputPort
{
    private ?int $summaryCount = null;

    /** @var array<string, Throwable> */
    private array $failures = [];

    public function recordMissing(WikiDailyDataset $dataset, Throwable $exception): void
    {
        $this->failures[$dataset->value] = $exception;
    }

    /** @return array<string, Throwable> */
    public function failures(): array
    {
        return $this->failures;
    }

    public function setSummaryCount(int $summaryCount): void
    {
        $this->summaryCount = $summaryCount;
    }

    public function summaryCount(): int
    {
        return $this->summaryCount ?? throw new LogicException('Daily summary import has not completed.');
    }
}
