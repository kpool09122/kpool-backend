<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;

class WikiDailyDatasetTest extends TestCase
{
    public function testEveryImportDatasetHasAStableName(): void
    {
        self::assertSame(['summary', 'inbound', 'outbound'], array_column(WikiDailyDataset::cases(), 'value'));
    }
}
