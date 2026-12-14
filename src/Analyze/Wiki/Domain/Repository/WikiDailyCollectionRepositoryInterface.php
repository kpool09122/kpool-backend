<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Repository;

use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyCollection;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;

interface WikiDailyCollectionRepositoryInterface
{
    public function find(UtcDate $day, WikiDailyDataset $dataset): ?WikiDailyCollection;

    /** Caller owns the transaction. */
    public function save(WikiDailyCollection $collection): void;
}
