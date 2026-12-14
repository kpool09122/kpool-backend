<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AnalyzeWikiMetrics;

class WikiDailyTrafficSnapshotTest extends TestCase
{
    /** @return list<array{string, string}> */
    public static function invalidDefinitions(): array
    {
        return [
            ['', '2'],
            ['1', '1'],
        ];
    }

    #[DataProvider('invalidDefinitions')]
    public function testRejectsInvalidTrafficDefinition(string $classificationVersion, string $schemaVersion): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WikiDailyTrafficSnapshot(
            new UtcDate('2020-01-01'),
            WikiTrafficDirection::Inbound,
            AnalyzeWikiMetrics::now(),
            [],
            $classificationVersion,
            $schemaVersion,
        );
    }

    public function testWikiCanOnlyAppearOncePerSnapshot(): void
    {
        $row = new WikiDailyTraffic(new WikiIdentifier('69200000-0000-7000-8000-000000000001'), []);
        $this->expectException(InvalidArgumentException::class);
        new WikiDailyTrafficSnapshot(new UtcDate('2020-01-01'), WikiTrafficDirection::Inbound, AnalyzeWikiMetrics::now(), [$row, $row]);
    }
}
