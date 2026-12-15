<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

class WikiTrafficDirectionTest extends TestCase
{
    public function testOnlyInboundAndOutboundAreTrafficDirections(): void
    {
        self::assertSame(['inbound', 'outbound'], array_column(WikiTrafficDirection::cases(), 'value'));
    }
}
