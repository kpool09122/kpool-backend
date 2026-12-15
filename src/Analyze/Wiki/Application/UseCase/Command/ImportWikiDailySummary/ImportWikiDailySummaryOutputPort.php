<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Throwable;

interface ImportWikiDailySummaryOutputPort
{
    public function recordSummaryFailure(Throwable $exception): void;

    public function recordTrafficFailure(WikiTrafficDirection $direction, Throwable $exception): void;

    public function setSummaryCount(int $summaryCount): void;
}
