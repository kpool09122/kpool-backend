<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\Exception;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;

class AdvertisementUpdateUnavailableExceptionTest extends TestCase
{
    public function testPreservesThePreviousException(): void
    {
        $previous = new RuntimeException('previous');
        $exception = new AdvertisementUpdateUnavailableException($previous);
        self::assertSame($previous, $exception->getPrevious());
        self::assertSame(0, $exception->getCode());
        self::assertNull((new AdvertisementUpdateUnavailableException())->getPrevious());
    }
}
