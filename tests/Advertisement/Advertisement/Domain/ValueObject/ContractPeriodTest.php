<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\ValueObject;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementInputViolation;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;

class ContractPeriodTest extends TestCase
{
    #[DataProvider('validPeriods')]
    public function testAcceptsUpToOneCalendarMonth(string $start, string $end): void
    {
        $startsAt = new DateTimeImmutable($start);
        $endsAt = new DateTimeImmutable($end);
        $period = new ContractPeriod($startsAt, $endsAt);
        self::assertSame($startsAt, $period->startsAt());
        self::assertSame($endsAt, $period->endsAt());
    }

    /** @return list<array{string, string}> */
    public static function validPeriods(): array
    {
        return [
            ['2026-01-01', '2026-02-01'],
            ['2026-01-31', '2026-02-28'],
            ['2028-01-31', '2028-02-29'],
            ['2026-12-31', '2027-01-31'],
            ['2026-04-30', '2026-05-30'],
            ['2026-01-01', '2026-01-02'],
        ];
    }

    #[DataProvider('invalidPeriods')]
    public function testRejectsInvalidPeriod(string $start, string $end, AdvertisementInputViolation $violation): void
    {
        $this->expectExceptionObject(new InvalidAdvertisementInputException($violation));
        new ContractPeriod(new DateTimeImmutable($start), new DateTimeImmutable($end));
    }

    /** @return list<array{string, string, AdvertisementInputViolation}> */
    public static function invalidPeriods(): array
    {
        return [
            ['2026-01-01', '2026-01-01', AdvertisementInputViolation::END_NOT_AFTER_START],
            ['2026-01-02', '2026-01-01', AdvertisementInputViolation::END_NOT_AFTER_START],
            ['2026-01-01', '2026-02-01 00:00:01', AdvertisementInputViolation::PERIOD_TOO_LONG],
            ['2026-01-31', '2026-03-01', AdvertisementInputViolation::PERIOD_TOO_LONG],
            ['2028-01-31', '2028-03-01', AdvertisementInputViolation::PERIOD_TOO_LONG],
            ['2026-04-30', '2026-05-31', AdvertisementInputViolation::PERIOD_TOO_LONG],
        ];
    }
}
