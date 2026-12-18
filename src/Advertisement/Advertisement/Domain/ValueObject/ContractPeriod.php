<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;

readonly class ContractPeriod
{
    public function __construct(
        private DateTimeImmutable $startsAt,
        private DateTimeImmutable $endsAt,
    ) {
        // Clamp to the last day of the following month rather than overflowing into another month.
        $nextMonth = $startsAt->modify('first day of next month');
        $maximum = $nextMonth->setDate(
            (int) $nextMonth->format('Y'),
            (int) $nextMonth->format('m'),
            min((int) $startsAt->format('d'), (int) $nextMonth->format('t')),
        );
        if ($endsAt <= $startsAt || $endsAt > $maximum) {
            throw new InvalidArgumentException('Contract period must be positive and at most one calendar month.');
        }
    }

    public function startsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function endsAt(): DateTimeImmutable
    {
        return $this->endsAt;
    }
}
