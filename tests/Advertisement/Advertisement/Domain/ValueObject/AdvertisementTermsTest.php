<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;

class AdvertisementTermsTest extends TestCase
{
    public function testPreservesMoneyPeriodAndRenewal(): void
    {
        $cpc = new Money(20, Currency::USD);
        $budget = new Money(20, Currency::USD);
        $period = new ContractPeriod(new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-02-01'));
        foreach ([true, false] as $renew) {
            $terms = new AdvertisementTerms($cpc, $period, $budget, $renew);
            self::assertSame($cpc, $terms->cpc());
            self::assertSame($budget, $terms->budget());
            self::assertSame($period, $terms->period());
            self::assertSame($renew, $terms->autoRenew());
        }
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsInvalidAmounts(int $cpc, Currency $cpcCurrency, int $budget, Currency $budgetCurrency): void
    {
        $period = new ContractPeriod(new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-02-01'));
        $this->expectException(InvalidArgumentException::class);
        new AdvertisementTerms(new Money($cpc, $cpcCurrency), $period, new Money($budget, $budgetCurrency), false);
    }

    /** @return list<array{int, Currency, int, Currency}> */
    public static function invalidAmounts(): array
    {
        return [[0, Currency::USD, 20, Currency::USD], [19, Currency::USD, 100, Currency::USD],
            [20, Currency::USD, 19, Currency::USD], [20, Currency::JPY, 100, Currency::USD],
            [20, Currency::USD, 100, Currency::KRW], [20, Currency::JPY, 100, Currency::JPY]];
    }
}
