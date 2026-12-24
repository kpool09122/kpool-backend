<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Principal\Domain\ValueObject\Action;

class ActionTest extends TestCase
{
    public function testContract(): void
    {
        self::assertSame(['advertisement_create', 'advertisement_read', 'advertisement_update', 'advertisement_delete', 'image_read', 'image_upload', 'image_delete', 'principal_group_read', 'principal_group_manage'], array_map(static fn (Action $action): string => $action->value, Action::cases()));
    }
}
