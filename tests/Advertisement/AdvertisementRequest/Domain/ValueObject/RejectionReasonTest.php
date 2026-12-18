<?php

declare(strict_types=1);

namespace Tests\Advertisement\AdvertisementRequest\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;

class RejectionReasonTest extends TestCase
{
    public function testPreservesReason(): void
    {
        self::assertSame('Invalid content', (string) new RejectionReason('Invalid content'));
        self::assertSame(str_repeat('あ', 1000), (string) new RejectionReason(str_repeat('あ', 1000)));
    }

    #[DataProvider('invalidReasons')]
    public function testRejectsInvalidReason(string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RejectionReason($reason);
    }

    /** @return list<array{string}> */
    public static function invalidReasons(): array
    {
        return [[''], ['  '], [str_repeat('あ', 1001)], [' '.str_repeat('あ', 1000)]];
    }
}
