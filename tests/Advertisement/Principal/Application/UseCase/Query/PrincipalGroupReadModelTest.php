<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Principal\Application\UseCase\Query\PrincipalGroupMemberReadModel;
use Source\Advertisement\Principal\Application\UseCase\Query\PrincipalGroupReadModel;
use Tests\Helper\StrTestHelper;

class PrincipalGroupReadModelTest extends TestCase
{
    public function testToArray(): void
    {
        $principalGroupIdentifier = StrTestHelper::generateUuid();
        $accountIdentifier = StrTestHelper::generateUuid();
        $roleIdentifier = StrTestHelper::generateUuid();
        $principalIdentifier = StrTestHelper::generateUuid();
        $identityIdentifier = StrTestHelper::generateUuid();
        $members = [new PrincipalGroupMemberReadModel($principalIdentifier, $identityIdentifier, 'alice', 'alice@example.com', 'suspended')];

        $readModel = new PrincipalGroupReadModel(
            principalGroupIdentifier: $principalGroupIdentifier,
            accountIdentifier: $accountIdentifier,
            name: 'Administrators',
            description: 'Manages group memberships.',
            roleIdentifiers: [$roleIdentifier],
            isDefault: false,
            members: $members,
        );

        $this->assertSame($principalGroupIdentifier, $readModel->principalGroupIdentifier());
        $this->assertSame($accountIdentifier, $readModel->accountIdentifier());
        $this->assertSame('Administrators', $readModel->name());
        $this->assertSame([$roleIdentifier], $readModel->roleIdentifiers());
        $this->assertFalse($readModel->isDefault());
        $this->assertSame($members, $readModel->members());
        $this->assertSame([
            'principalGroupIdentifier' => $principalGroupIdentifier,
            'accountIdentifier' => $accountIdentifier,
            'name' => 'Administrators',
            'description' => 'Manages group memberships.',
            'roleIdentifiers' => [$roleIdentifier],
            'isDefault' => false,
            'members' => [[
                'status' => 'suspended',
                'principalIdentifier' => $principalIdentifier,
                'identityIdentifier' => $identityIdentifier,
                'identityName' => 'alice',
                'email' => 'alice@example.com',
            ]],
        ], $readModel->toArray());
    }
}
