<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Factory;

use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyTrafficReport;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

interface WikiDailyTrafficReportFactoryInterface
{
    public function create(UtcDate $day, WikiTrafficDirection $direction): WikiDailyTrafficReport;
}
