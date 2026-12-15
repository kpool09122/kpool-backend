<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Analyze\Shared\Domain\ValueObject\ReportingPeriod;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInput;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AnalyzeWikiMetrics;

class GetWikiTrafficReportInputTest extends TestCase
{
    public function testPreservesRequiredTypedExecutionIdentityPeriodAndSingleWiki(): void
    {
        $principal = new PrincipalIdentifier('69200000-0000-7000-8000-000000000001');
        $wiki = new WikiIdentifier('69200000-0000-7000-8000-000000000002');
        $day = new UtcDate('2020-01-01');
        $period = new ReportingPeriod($day, $day, AnalyzeWikiMetrics::now());
        $input = new GetWikiTrafficReportInput($principal, $period, $wiki);
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame($wiki, $input->wikiIdentifier());
        self::assertSame($period, $input->period());
    }
}
