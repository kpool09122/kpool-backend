<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Throwable;

interface ImportWikiDailySummaryOutputPort
{
    public function recordMissing(WikiDailyDataset $dataset, Throwable $exception): void;

    public function setSummaryCount(int $summaryCount): void;
}
