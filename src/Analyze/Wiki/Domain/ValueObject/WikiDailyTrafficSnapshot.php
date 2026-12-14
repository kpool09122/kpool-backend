<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Service\TrafficClassifier;

final readonly class WikiDailyTrafficSnapshot
{
    /** @param list<WikiDailyTraffic> $traffic */
    public function __construct(
        public UtcDate $day,
        public WikiTrafficDirection $direction,
        public DateTimeImmutable $collectedAt,
        public array $traffic,
        public string $classificationVersion = TrafficClassifier::VERSION,
        public string $schemaVersion = '2',
    ) {
        if ($classificationVersion === '' || $schemaVersion !== '2') {
            throw new InvalidArgumentException('Invalid traffic definition.');
        }
        $wikiIdentifiers = [];
        foreach ($traffic as $row) {
            $wikiIdentifier = (string) $row->wikiIdentifier;
            if (isset($wikiIdentifiers[$wikiIdentifier])) {
                throw new InvalidArgumentException('A snapshot requires unique Wiki results.');
            }
            $wikiIdentifiers[$wikiIdentifier] = true;
        }
    }
}
