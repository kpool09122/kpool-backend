<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\ValueObject;

enum WikiDailyCollectionStatus: string
{
    case Measured = 'measured';
    case NotCollected = 'not_collected';
    case Missing = 'missing';
}
