<?php

declare(strict_types=1);

namespace Tests\Monetization\Principal\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Principal\Domain\ValueObject\Action;

class ActionTest extends TestCase
{
    public function testContract(): void
    {
        self::assertSame(['prepaid_top_up_create', 'principal_group_read', 'principal_group_manage', 'card_registration_prepare', 'payment_method_read', 'payment_method_delete', 'payment_method_register', 'bank_account_manage'], array_map(static fn (Action $action): string => $action->value, Action::cases()));
    }
}
