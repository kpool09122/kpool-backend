<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;

class TopUpIdempotencyKeyTest extends TestCase
{
    public function testValidValue(): void
    {
        $value = 'Checkout_1-a';
        self::assertSame($value, (string) new TopUpIdempotencyKey($value));
    }

    /** @return iterable<array{string}> */
    public static function invalidValues(): iterable
    {
        yield [''];
        yield ['with space'];
        yield ['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'];
        yield ['日本語'];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValue(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TopUpIdempotencyKey($value);
    }
}
