<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionStatus;

class WikiDailyCollectionStatusTest extends TestCase
{
    public function testCollectionStatesHaveStableStorageValues(): void
    {
        self::assertSame(['measured', 'not_collected', 'missing'], array_column(WikiDailyCollectionStatus::cases(), 'value'));
    }
}
