<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Query;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Application\UseCase\Query\ListPrincipalGroups\ListPrincipalGroupsInput;
use Source\Advertisement\Principal\Application\UseCase\Query\ListPrincipalGroups\ListPrincipalGroupsInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class ListPrincipalGroupsTest extends TestCase
{
    public function testReturnsOnlyEffectiveAccountGroupsAndMembersWithoutWrites(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        CreateIdentity::create($identity, ['identityName' => 'alice', 'email' => 'alice@example.com']);
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        DB::table('advertisement_principals')->insert(['id' => (string) $principal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        $group = StrTestHelper::generateUuid();
        DB::table('advertisement_principal_groups')->insert(['id' => $group, 'account_id' => (string) $account, 'name' => 'Owners', 'description' => 'Owners group', 'is_default' => false]);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $group, 'principal_id' => (string) $principal]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => $group, 'role_id' => '09820000-0000-7000-8000-000000000003']);
        $accountPrincipal = StrTestHelper::generateUuid();
        $accountGroup = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $accountPrincipal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_groups')->insert(['id' => $accountGroup, 'account_id' => (string) $account, 'name' => 'Direct', 'is_default' => false]);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_group_id' => $accountGroup, 'principal_id' => $accountPrincipal]);
        $query = $this->app()->make(ListPrincipalGroupsInterface::class);
        $result = $query->process(new ListPrincipalGroupsInput($account, $principal));
        self::assertCount(1, $result);
        self::assertSame([
            'principalGroupIdentifier' => $group,
            'accountIdentifier' => (string) $account,
            'name' => 'Owners',
            'description' => 'Owners group',
            'roleIdentifiers' => ['09820000-0000-7000-8000-000000000003'],
            'isDefault' => false,
            'members' => [[
                'status' => 'active',
                'principalIdentifier' => (string) $principal,
                'identityIdentifier' => (string) $identity,
                'identityName' => 'alice',
                'email' => 'alice@example.com',
            ]],
        ], $result[0]->toArray());
        self::assertSame(1, DB::table('advertisement_principals')->count());
        self::assertSame(1, DB::table('advertisement_principal_groups')->count());
    }
}
