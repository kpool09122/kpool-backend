<?php

declare(strict_types=1);

namespace Tests\Database\Seeders;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Domain\Entity\Principal;
use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\Repository\PolicyRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\RoleRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalGroupIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\CreateAccount;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class AdvertisementAuthorizationSeederTest extends TestCase
{
    public function testExistingAccountsReceiveOneAdministratorGroupWithoutChangingMemberships(): void
    {
        $data = AdvertisementImageTestData::create(Role::OWNER);
        $groups = DB::table('advertisement_principal_groups')->where('name', 'Administrator')->get();
        self::assertCount(1, $groups);
        $administrator = $groups->first();
        self::assertNotNull($administrator);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $administrator->id, 'principal_id' => (string) $data->principal, 'created_at' => '2020-01-01', 'updated_at' => '2020-01-01']);
        $memberships = DB::table('advertisement_principal_group_memberships')->orderBy('principal_group_id')->get()->all();
        $this->seed(AdvertisementAuthorizationSeeder::class);
        $this->seed(AdvertisementAuthorizationSeeder::class);
        self::assertSame(1, DB::table('advertisement_principal_groups')->where('name', 'Administrator')->count());
        self::assertEquals($memberships, DB::table('advertisement_principal_group_memberships')->orderBy('principal_group_id')->get()->all());
        self::assertSame(1, DB::table('advertisement_principal_group_memberships')->where('principal_group_id', $administrator->id)->count());
        self::assertSame((string) $data->account, $administrator->account_id);
    }

    public function testOnlyAdministratorInitiallyHasImagePermissions(): void
    {
        $this->seed(AdvertisementAuthorizationSeeder::class);
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        foreach ([Role::OWNER, Role::GENERAL, Role::ADMINISTRATOR] as $name) {
            $role = $this->app()->make(RoleRepositoryInterface::class)->findSystemByName($name);
            self::assertNotNull($role);
            $principal = new Principal(new PrincipalIdentifier(StrTestHelper::generateUuid()), new IdentityIdentifier(StrTestHelper::generateUuid()), $account, PrincipalStatus::ACTIVE);
            $group = new PrincipalGroup(new PrincipalGroupIdentifier(StrTestHelper::generateUuid()), $name, [$role->roleIdentifier()], $account, false, null, [$principal->principalIdentifier()]);
            foreach ([Action::IMAGE_READ, Action::IMAGE_UPLOAD] as $action) {
                self::assertSame($name === Role::ADMINISTRATOR, $this->app()->make(PolicyEvaluatorInterface::class)->evaluate($principal, $action, new Resource(ResourceType::IMAGE, $account), [$group]));
            }
            self::assertSame($name === Role::OWNER, $this->app()->make(PolicyEvaluatorInterface::class)->evaluate($principal, Action::PRINCIPAL_GROUP_MANAGE, new Resource(ResourceType::PRINCIPAL_GROUP, $account), [$group]));
        }
    }

    public function testMasterInitializationIsIdempotentWithoutEnrollingUsers(): void
    {
        self::assertTrue($this->app()->bound(PolicyEvaluatorInterface::class));
        $this->seed(MasterDataSeeder::class);
        $before = [];
        $tables = [
            'advertisement_roles' => ['id', 'account_id', 'name'],
            'advertisement_policies' => ['id', 'account_id', 'name', 'statements'],
            'advertisement_role_policy_attachments' => ['role_id', 'policy_id'],
        ];
        foreach ($tables as $table => $columns) {
            $before[$table] = DB::table($table)->select($columns)->orderBy($columns[0])->orderBy($columns[1])->get()->all();
            self::assertNotEmpty($before[$table]);
        }
        $this->seed(MasterDataSeeder::class);
        foreach ($before as $table => $rows) {
            $columns = $tables[$table];
            self::assertEquals($rows, DB::table($table)->select($columns)->orderBy($columns[0])->orderBy($columns[1])->get()->all());
        }
        self::assertSame(0, DB::table('advertisement_principals')->count());
        self::assertSame(0, DB::table('advertisement_principal_groups')->count());
        self::assertSame(0, DB::table('advertisement_principal_group_memberships')->count());
    }

    public function testRepeatedMasterInitializationRestoresCanonicalGrants(): void
    {
        $this->seed(MasterDataSeeder::class);
        $roleRepository = $this->app()->make(RoleRepositoryInterface::class);
        $role = $roleRepository->findSystemByName(Role::OWNER);
        self::assertNotNull($role);
        $policyId = (string) $role->policies()[0];
        DB::table('advertisement_policies')->where('id', $policyId)->update(['statements' => '[]']);
        DB::table('advertisement_role_policy_attachments')->where('role_id', (string) $role->roleIdentifier())->delete();
        $this->seed(MasterDataSeeder::class);
        $restored = $roleRepository->findSystemByName(Role::OWNER);
        self::assertNotNull($restored);
        self::assertSame((string) $role->roleIdentifier(), (string) $restored->roleIdentifier());
        self::assertCount(2, $restored->policies());
        $policies = $this->app()->make(PolicyRepositoryInterface::class)->findByIds($restored->policies());
        foreach ($policies as $policy) {
            self::assertCount(1, $policy->statements());
        }
        self::assertSame($roleRepository, $this->app()->make(RoleRepositoryInterface::class));
        self::assertSame($this->app()->make(PolicyEvaluatorInterface::class), $this->app()->make(PolicyEvaluatorInterface::class));
    }

    public function testOwnerAndGeneralHaveDifferentGroupPermissionsWithinTheirAccount(): void
    {
        $this->seed(MasterDataSeeder::class);
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account);
        $roleRepository = $this->app()->make(RoleRepositoryInterface::class);
        $policyEvaluator = $this->app()->make(PolicyEvaluatorInterface::class);
        foreach ([Role::OWNER, Role::GENERAL] as $name) {
            $role = $roleRepository->findSystemByName($name);
            self::assertNotNull($role);
            $principal = new Principal(new PrincipalIdentifier(StrTestHelper::generateUuid()), new IdentityIdentifier(StrTestHelper::generateUuid()), $account, PrincipalStatus::ACTIVE);
            $group = new PrincipalGroup(new PrincipalGroupIdentifier(StrTestHelper::generateUuid()), $name, [$role->roleIdentifier()], $account, $name === Role::GENERAL, null, [$principal->principalIdentifier()]);
            self::assertTrue($policyEvaluator->evaluate($principal, Action::PRINCIPAL_GROUP_READ, new Resource(ResourceType::PRINCIPAL_GROUP, $account), [$group]));
            self::assertSame($name === Role::OWNER, $policyEvaluator->evaluate($principal, Action::PRINCIPAL_GROUP_MANAGE, new Resource(ResourceType::PRINCIPAL_GROUP, $account), [$group]));
            self::assertFalse($policyEvaluator->evaluate($principal, Action::PRINCIPAL_GROUP_READ, new Resource(ResourceType::PRINCIPAL_GROUP, new AccountIdentifier(StrTestHelper::generateUuid())), [$group]));
        }
    }
}
