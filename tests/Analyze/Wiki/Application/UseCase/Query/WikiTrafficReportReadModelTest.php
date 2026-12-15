<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Application\UseCase\Query\WikiTrafficReportReadModel;

class WikiTrafficReportReadModelTest extends TestCase
{
    public function testSerializationPreservesZeroNullAndEmptyBreakdowns(): void
    {
        $wiki = ['wikiIdentifier' => '69200000-0000-7000-8000-000000000001', 'displayName' => null, 'language' => null];
        $day = ['day' => '2020-01-01', 'availability' => 'measured', 'denominator' => '0', 'quality' => [], 'updatedAt' => '2020-01-05T00:00:00Z', 'classificationVersion' => '1', 'schemaVersion' => '2'];
        $inbound = ['denominator' => '0', 'availability' => 'measured', 'quality' => [], 'updatedAt' => $day['updatedAt'], 'categories' => [['category' => 'wiki', 'count' => '0', 'percentage' => null, 'breakdown' => []]], 'days' => [$day]];
        $outbound = ['denominator' => null, 'availability' => 'not_collected', 'quality' => ['not_collected'], 'updatedAt' => null, 'categories' => [], 'days' => []];
        $data = (new WikiTrafficReportReadModel('2020-01-01', '2020-01-01', $wiki, $inbound, $outbound))->toArray();
        self::assertSame(['from' => '2020-01-01', 'to' => '2020-01-01', 'wiki' => $wiki, 'inbound' => $inbound, 'outbound' => $outbound], $data);
    }
}
