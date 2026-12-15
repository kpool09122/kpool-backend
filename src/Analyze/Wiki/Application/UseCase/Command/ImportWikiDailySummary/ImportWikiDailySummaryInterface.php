<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Source\Analyze\Shared\Domain\Exception\MetricDefinitionMismatchException;
use Source\Analyze\Wiki\Domain\Exception\InvalidDailySummaryException;

interface ImportWikiDailySummaryInterface
{
    /**
     * @throws InvalidDailySummaryException
     * @throws MetricDefinitionMismatchException
     */
    public function process(ImportWikiDailySummaryInputPort $input, ImportWikiDailySummaryOutputPort $output): void;
}
