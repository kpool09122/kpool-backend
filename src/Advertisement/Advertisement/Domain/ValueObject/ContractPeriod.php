<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

use DateTimeImmutable;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementInputViolation;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;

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
        if ($endsAt <= $startsAt) {
            throw new InvalidAdvertisementInputException(AdvertisementInputViolation::END_NOT_AFTER_START);
        }
        if ($endsAt > $maximum) {
            throw new InvalidAdvertisementInputException(AdvertisementInputViolation::PERIOD_TOO_LONG);
        }
    }

    public function ensureStartIsNotInPast(DateTimeImmutable $now): void
    {
        if ($this->startsAt < $now) {
            throw new InvalidAdvertisementInputException(AdvertisementInputViolation::START_IN_PAST);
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
