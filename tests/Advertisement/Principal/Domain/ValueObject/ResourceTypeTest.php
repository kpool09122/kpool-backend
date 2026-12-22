<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;

class ResourceTypeTest extends TestCase
{
    public function testContract(): void
    {
        self::assertSame(['advertisement', 'image', 'principal_group'], array_map(static fn (ResourceType $type): string => $type->value, ResourceType::cases()));
    }
}
