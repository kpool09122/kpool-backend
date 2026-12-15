<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport;

use Source\Analyze\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Analyze\Shared\Domain\ValueObject\ReportingPeriod;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

interface GetWikiTrafficReportInputPort
{
    public function principalIdentifier(): PrincipalIdentifier;

    public function period(): ReportingPeriod;

    public function wikiIdentifier(): WikiIdentifier;
}
