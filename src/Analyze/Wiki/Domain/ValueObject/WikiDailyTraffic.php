<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\ValueObject;

use InvalidArgumentException;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

/**
 * Read contract for #959: each direction has its own additive denominator (total).
 * Sum of all breakdown counts equals total, including wiki/unknown and direct_unknown.
 * A successful collection for this day and direction with no Wiki row means measured zero.
 * A missing collection may retain an older successful snapshot.
 * An explicit Wiki row with total=0 is also measured zero; inspect its quality before using percentages.
 * quality=[] is complete; nonempty quality must never be presented as complete 100%.
 * Failed acquisition is not a snapshot: retain the previous confirmed row and rerun.
 */
final readonly class WikiDailyTraffic
{
    /** @param list<array{category: string, counterpart: string, count: int}> $breakdown
     * @param list<string> $quality
     */
    public function __construct(
        public WikiIdentifier $wikiIdentifier,
        public array $breakdown,
        public array $quality = [],
    ) {
        $keys = [];
        $total = 0;
        foreach ($breakdown as $row) {
            new TrafficBucket($row['category'], $row['counterpart']);
            $key = $row['category'] . ':' . $row['counterpart'];
            if ($row['count'] < 0 || isset($keys[$key]) || $row['count'] > PHP_INT_MAX - $total) {
                throw new InvalidArgumentException('Invalid traffic counts.');
            }
            $keys[$key] = true;
            $total += $row['count'];
        }
    }

    public function isComplete(): bool
    {
        return $this->quality === [];
    }

    public function total(): int
    {
        return array_sum(array_column($this->breakdown, 'count'));
    }
}
