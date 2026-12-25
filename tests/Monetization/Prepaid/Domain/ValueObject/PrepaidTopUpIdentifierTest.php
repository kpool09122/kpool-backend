<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Tests\Helper\StrTestHelper;

class PrepaidTopUpIdentifierTest extends TestCase
{
    public function testValidValue(): void
    {
        $value = StrTestHelper::generateUuid();
        self::assertSame($value, (string) new PrepaidTopUpIdentifier($value));
    }

    /** @return iterable<array{string}> */
    public static function invalidValues(): iterable
    {
        yield ['bad-id'];
        yield [''];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValue(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PrepaidTopUpIdentifier($value);
    }
}
