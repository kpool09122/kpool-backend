<?php

declare(strict_types=1);

namespace Tests\Advertisement\Support;

use DateTimeImmutable;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class AdvertisementFixture
{
    public static function id(int $n = 1): string
    {
        return sprintf('69200000-0000-7000-8000-%012d', $n);
    }

    public static function creative(int $n = 1): Creative
    {
        $image = new ImageIdentifier(self::id($n));

        return new Creative($image, new DestinationUrl('https://example.com/'.$n), $image);
    }

    public static function terms(int $cpc = 20, ?DateTimeImmutable $startsAt = null): AdvertisementTerms
    {
        $period = $startsAt === null
            ? new ContractPeriod(new DateTimeImmutable('2026-01-31'), new DateTimeImmutable('2026-02-28'))
            : new ContractPeriod($startsAt, $startsAt->modify('+20 days'));

        return new AdvertisementTerms(new Money($cpc, Currency::USD), $period, new Money(10000, Currency::USD), true);
    }

    public static function request(?AdvertisementIdentifier $target = null, int $account = 1, int $wiki = 1): AdvertisementRequest
    {
        return new AdvertisementRequest(
            new AdvertisementRequestIdentifier(self::id()),
            new AccountIdentifier(self::id($account)),
            new PrincipalIdentifier(self::id()),
            new WikiIdentifier(self::id($wiki)),
            self::creative(2),
            self::terms(30),
            new DateTimeImmutable('2026-01-01'),
            advertisementIdentifier: $target,
            status: AdvertisementRequestStatus::PENDING,
            reviewedBy: null,
            reviewedAt: null,
            rejectionReason: null,
        );
    }
}
