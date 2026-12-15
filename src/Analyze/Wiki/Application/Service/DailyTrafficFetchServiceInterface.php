<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\Service;

use DateTimeImmutable;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Application\Exception\IncompleteDailyMetricsException;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

interface DailyTrafficFetchServiceInterface
{
    /**
     * @return list<WikiDailyTraffic> An empty report contains no measurements for this direction.
     *
     * @throws IncompleteDailyMetricsException
     */
    public function fetch(UtcDate $day, DateTimeImmutable $now, int $maxPages, WikiTrafficDirection $direction): array;
}
