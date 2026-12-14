<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Infrastructure\Factory;

use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Entity\WikiDailyCollection;
use Source\Analyze\Wiki\Domain\Factory\WikiDailyCollectionFactoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyCollectionIdentifier;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;

final readonly class WikiDailyCollectionFactory implements WikiDailyCollectionFactoryInterface
{
    public function __construct(private UuidGeneratorInterface $uuidGenerator)
    {
    }

    public function create(UtcDate $day, WikiDailyDataset $dataset): WikiDailyCollection
    {
        return new WikiDailyCollection(new WikiDailyCollectionIdentifier($this->uuidGenerator->generate()), $day, $dataset);
    }
}
