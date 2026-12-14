<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\ValueObject;

enum WikiDailyDataset: string
{
    case Summary = 'summary';
    case Inbound = 'inbound';
    case Outbound = 'outbound';

}
