<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficReportIdentifier;

class WikiDailyTrafficReportIdentifierTest extends TestCase
{
    public function testStoresTheUuid(): void
    {
        $uuid = '69200000-0000-7000-8000-000000000001';
        self::assertSame($uuid, (string) new WikiDailyTrafficReportIdentifier($uuid));
    }

    public function testRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WikiDailyTrafficReportIdentifier('not-a-uuid');
    }
}
