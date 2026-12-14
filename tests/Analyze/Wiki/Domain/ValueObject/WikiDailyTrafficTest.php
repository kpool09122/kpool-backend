<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class WikiDailyTrafficTest extends TestCase
{
    public function testDenominatorConservesEveryBreakdownIncludingUnknown(): void
    {
        $snapshot = new WikiDailyTraffic(new WikiIdentifier('69200000-0000-7000-8000-000000000001'), [['category' => 'wiki', 'counterpart' => '', 'count' => 3], ['category' => 'direct_unknown', 'counterpart' => '', 'count' => 2]]);
        self::assertSame(5, $snapshot->total());
        self::assertSame([], $snapshot->quality);
    }

    /** @return list<array{list<array{category: string, counterpart: string, count: int}>}> */
    public static function invalidCounts(): array
    {
        return [
            [[['category' => 'wiki', 'counterpart' => '', 'count' => -1]]],
            [[['category' => 'wiki', 'counterpart' => '', 'count' => 1], ['category' => 'wiki', 'counterpart' => '', 'count' => 2]]],
            [[['category' => 'wiki', 'counterpart' => '', 'count' => PHP_INT_MAX], ['category' => 'direct_unknown', 'counterpart' => '', 'count' => 1]]],
        ];
    }

    /** @param list<array{category: string, counterpart: string, count: int}> $counts */
    #[DataProvider('invalidCounts')]
    public function testInvalidAndOverflowingCountsCannotBePublished(array $counts): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WikiDailyTraffic(new WikiIdentifier('69200000-0000-7000-8000-000000000001'), $counts);
    }
}
