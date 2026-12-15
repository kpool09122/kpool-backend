<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\Entity;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyTrafficReport;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficReportIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Tests\Helper\AnalyzeWikiMetrics;

class WikiDailyTrafficReportTest extends TestCase
{
    public function testTrafficStateTransitionsKeepIdentityAndLastConfirmedSnapshot(): void
    {
        $report = $this->report(WikiTrafficDirection::Inbound);
        $identifier = $report->identifier;
        self::assertFalse($report->isMeasured());
        self::assertNull($report->lastConfirmed());

        $snapshot = new WikiDailyTrafficSnapshot($report->day, WikiTrafficDirection::Inbound, AnalyzeWikiMetrics::now(), []);
        $report->recordSnapshot($snapshot);
        self::assertTrue($report->isMeasured());
        self::assertSame($snapshot, $report->current());

        $report->markUnmeasured();
        self::assertFalse($report->isMeasured());
        self::assertNull($report->current());
        self::assertSame($snapshot, $report->lastConfirmed());

        self::assertSame($identifier, $report->identifier);
    }

    public function testDoesNotAcceptTrafficFromAnotherDayOrDirection(): void
    {
        $report = $this->report(WikiTrafficDirection::Inbound);
        $this->expectException(InvalidArgumentException::class);
        $report->recordSnapshot(new WikiDailyTrafficSnapshot($report->day->next(), WikiTrafficDirection::Outbound, AnalyzeWikiMetrics::now(), []));
    }

    private function report(WikiTrafficDirection $direction): WikiDailyTrafficReport
    {
        return new WikiDailyTrafficReport(
            new WikiDailyTrafficReportIdentifier('69200000-0000-7000-8000-000000000001'),
            new UtcDate('2020-01-01'),
            $direction,
        );
    }
}
