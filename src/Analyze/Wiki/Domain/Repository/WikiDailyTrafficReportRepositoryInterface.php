<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Repository;

use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyTrafficReport;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

interface WikiDailyTrafficReportRepositoryInterface
{
    public function find(UtcDate $day, WikiTrafficDirection $direction): ?WikiDailyTrafficReport;

    /** Caller owns the transaction. */
    public function save(WikiDailyTrafficReport $collection): void;
}
