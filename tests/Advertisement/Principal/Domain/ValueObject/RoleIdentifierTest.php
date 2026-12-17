<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Principal\Domain\ValueObject\RoleIdentifier;

class RoleIdentifierTest extends TestCase
{
    public function testRejectsInvalidIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RoleIdentifier('invalid-identifier');
    }

    public function testIdentifierRoundTrips(): void
    {
        self::assertSame('69200000-0000-7000-8000-000000000099', (string) new RoleIdentifier('69200000-0000-7000-8000-000000000099'));
    }
}
