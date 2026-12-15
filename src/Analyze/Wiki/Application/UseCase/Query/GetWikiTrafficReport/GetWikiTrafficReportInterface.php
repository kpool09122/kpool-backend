<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport;

use Source\Analyze\Shared\Domain\Exception\UnauthorizedException;
use Source\Analyze\Wiki\Application\UseCase\Query\WikiTrafficReportReadModel;

interface GetWikiTrafficReportInterface
{
    /** @throws UnauthorizedException */
    public function process(GetWikiTrafficReportInputPort $input): WikiTrafficReportReadModel;
}
