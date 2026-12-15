<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport;

use Source\Analyze\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Analyze\Shared\Domain\ValueObject\ReportingPeriod;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class GetWikiTrafficReportInput implements GetWikiTrafficReportInputPort
{
    public function __construct(private PrincipalIdentifier $principalIdentifier, private ReportingPeriod $period, private WikiIdentifier $wikiIdentifier)
    {
    }

    public function principalIdentifier(): PrincipalIdentifier
    {
        return $this->principalIdentifier;
    }

    public function period(): ReportingPeriod
    {
        return $this->period;
    }

    public function wikiIdentifier(): WikiIdentifier
    {
        return $this->wikiIdentifier;
    }
}
