<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Infrastructure\Factory;

use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyTrafficReport;
use Source\Analyze\Wiki\Domain\Factory\WikiDailyTrafficReportFactoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficReportIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;

final readonly class WikiDailyTrafficReportFactory implements WikiDailyTrafficReportFactoryInterface
{
    public function __construct(private UuidGeneratorInterface $uuidGenerator)
    {
    }

    public function create(UtcDate $day, WikiTrafficDirection $direction): WikiDailyTrafficReport
    {
        return new WikiDailyTrafficReport(new WikiDailyTrafficReportIdentifier($this->uuidGenerator->generate()), $day, $direction);
    }
}
