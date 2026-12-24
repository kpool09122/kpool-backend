<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementInputViolation;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;

class DestinationUrlTest extends TestCase
{
    public function testPreservesUrl(): void
    {
        self::assertSame('https://example.com/path?q=1#top', (string) new DestinationUrl('https://example.com/path?q=1#top'));
        self::assertSame('http://example.com', (string) new DestinationUrl('http://example.com'));
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsInvalidUrl(string $url): void
    {
        $this->expectExceptionObject(new InvalidAdvertisementInputException(AdvertisementInputViolation::INVALID_DESTINATION_URL));
        new DestinationUrl($url);
    }

    /** @return list<array{string}> */
    public static function invalidUrls(): array
    {
        return [[''], ['javascript:alert(1)'], ['data:text/html,test'], ['//example.com'],
            ['ftp://example.com'], ['https://user:pass@example.com'], ["https://example.com/\nfoo"],
            [' https://example.com'], ["https://example.com\n"]];
    }
}
