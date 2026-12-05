<?php

declare(strict_types=1);

namespace Tests\Analyze\Shared\Infrastructure\Service;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Shared\Domain\ValueObject\RegionalMetricObservation;
use Source\Analyze\Shared\Infrastructure\Service\RegionalMetricGroup;

class RegionalMetricGroupTest extends TestCase
{
    public function testSingleSourceKeepsItsOriginalMeasurement(): void
    {
        $observation = new RegionalMetricObservation('KR', 'KR-42', 'application_users', '10');
        $group = new RegionalMetricGroup($observation);
        $group->add($observation, 'KR', 'Gangwon');

        self::assertFalse($group->requiresAggregation());
        self::assertSame($observation, $group->observation());
    }

    public function testCombinedMeasurementPreservesAttributionAndQualityWithoutAddingSamples(): void
    {
        $first = new RegionalMetricObservation('JP', '', 'engagement_seconds', '10.5', 8, ['region_unknown'], 'wiki', 'translation', 'ja');
        $second = new RegionalMetricObservation('JP', '', 'engagement_seconds', '20.5', 6, ['region_unmapped'], 'wiki', 'translation', 'ja');
        $group = new RegionalMetricGroup($first);
        $group->add($first, 'JP', '(not set)');
        $group->add($second, 'JP', 'Unmapped place');
        $combined = $group->aggregatedObservation('31', 10);

        self::assertTrue($group->requiresAggregation());
        self::assertSame('JP', $combined->country);
        self::assertSame('', $combined->region);
        self::assertSame('engagement_seconds', $combined->metric);
        self::assertSame('31', $combined->value);
        self::assertSame(10, $combined->denominator);
        self::assertSame(['region_unknown', 'region_unmapped'], $combined->quality);
        self::assertSame('wiki', $combined->wikiIdentifier);
        self::assertSame('translation', $combined->translationSetIdentifier);
        self::assertSame('ja', $combined->language);
    }
}
