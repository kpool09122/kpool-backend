<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Factory;

use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyCollection;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;

interface WikiDailyCollectionFactoryInterface
{
    public function create(UtcDate $day, WikiDailyDataset $dataset): WikiDailyCollection;
}
