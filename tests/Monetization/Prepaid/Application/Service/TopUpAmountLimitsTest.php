<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Application\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Monetization\Prepaid\Application\Exception\TopUpAmountOutOfRangeException;
use Source\Monetization\Prepaid\Application\Exception\TopUpConfigurationException;
use Source\Monetization\Prepaid\Application\Service\TopUpAmountLimits;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;

class TopUpAmountLimitsTest extends TestCase
{
    /** @return iterable<string, array{?int, ?int}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'missing minimum' => [null, 10000];
        yield 'missing maximum' => [100, null];
        yield 'negative minimum' => [-1, 10000];
        yield 'reversed' => [10000, 100];
        yield 'provider precision' => [1, 100000000];
    }

    #[DataProvider('invalidConfigurations')]
    public function testFailsClosedWithoutValidBusinessLimits(?int $minimum, ?int $maximum): void
    {
        $this->expectException(TopUpConfigurationException::class);
        (new TopUpAmountLimits($minimum, $maximum))->validate(new Money(1000, Currency::USD));
    }

    /** @return iterable<string, array{int, Currency}> */
    public static function invalidAmounts(): iterable
    {
        yield 'zero' => [0, Currency::USD];
        yield 'under minimum' => [99, Currency::USD];
        yield 'over maximum' => [10001, Currency::USD];
        yield 'other currency' => [1000, Currency::JPY];
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsOutOfRangeOrNonUsd(int $amount, Currency $currency): void
    {
        $this->expectException(TopUpAmountOutOfRangeException::class);
        (new TopUpAmountLimits(100, 10000))->validate(new Money($amount, $currency));
    }

    public function testAcceptsInclusiveBoundaries(): void
    {
        $limits = new TopUpAmountLimits(100, 10000);
        $limits->validate(new Money(100, Currency::USD));
        $limits->validate(new Money(10000, Currency::USD));
        $this->addToAssertionCount(2);
    }
}
