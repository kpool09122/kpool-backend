<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\PrincipalGroupMembers;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalGroupIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;

class PrincipalGroupMembersTest extends TestCase
{
    public function testPreservesInstances(): void
    {
        $id = new PrincipalGroupIdentifier('019c9b4c-0000-7000-8000-000000000001');
        $members = [new PrincipalIdentifier('019c9b4c-0000-7000-8000-000000000002')];
        $subject = new PrincipalGroupMembers($id, $members);
        self::assertSame($id, $subject->principalGroupIdentifier());
        self::assertSame($members, $subject->principalIdentifiers());
    }
}
