<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Query;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\ListMembers\ListMembersInput;
use Source\Advertisement\Principal\Application\UseCase\Query\ListMembers\ListMembersInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\ListPrincipalGroups\ListPrincipalGroupsInput;
use Source\Advertisement\Principal\Application\UseCase\Query\ListPrincipalGroups\ListPrincipalGroupsInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\AdvertisementPrincipalTestData;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class ManagementQueriesTest extends TestCase
{
    /** @return array<string, array{bool}> */
    public static function queries(): array
    {
        return ['groups' => [true], 'members' => [false]];
    }

    /** @return array{AccountIdentifier, PrincipalIdentifier, string} */
    private function owner(?IdentityIdentifier $identity = null): array
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        if ($identity === null) {
            $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
            CreateIdentity::create($identity, ['email' => (string) $identity . '@example.com']);
        }
        $accountPrincipal = StrTestHelper::generateUuid();
        $accountGroup = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $accountPrincipal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_groups')->insert(['id' => $accountGroup, 'account_id' => (string) $account, 'name' => 'Direct', 'is_default' => false]);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_group_id' => $accountGroup, 'principal_id' => $accountPrincipal]);
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $group = StrTestHelper::generateUuid();
        DB::table('advertisement_principals')->insert(['id' => (string) $principal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('advertisement_principal_groups')->insert(['id' => $group, 'account_id' => (string) $account, 'name' => 'Owners', 'is_default' => false, 'created_at' => now()]);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $group, 'principal_id' => (string) $principal]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => $group, 'role_id' => '09820000-0000-7000-8000-000000000003']);

        return [$account, $principal, $group];
    }

    #[DataProvider('queries')]
    public function testFreshAuthorizationRejectsMissingStoppedReadOnlyAndExplicitDeny(bool $groups): void
    {
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        [$account, $principal, $group] = $this->owner();
        $query = $groups ? $this->app()->make(ListPrincipalGroupsInterface::class) : $this->app()->make(ListMembersInterface::class);
        $input = $groups ? new ListPrincipalGroupsInput($account, $principal) : new ListMembersInput($account, $principal);
        self::assertCount(1, $query->process($input));
        foreach (['suspended', 'forced_stop', 'read_only', 'no_grant', 'deny', 'missing'] as $case) {
            DB::table('advertisement_principals')->where('id', (string) $principal)->update(['status' => in_array($case, ['suspended', 'forced_stop'], true) ? $case : 'active']);
            DB::table('advertisement_principal_group_role_attachments')->where('principal_group_id', $group)->update(['role_id' => in_array($case, ['read_only', 'no_grant'], true) ? '09820000-0000-7000-8000-000000000004' : '09820000-0000-7000-8000-000000000003']);
            if ($case === 'no_grant') {
                DB::table('advertisement_principal_group_role_attachments')->where('principal_group_id', $group)->delete();
            }
            if ($case === 'deny') {
                DB::table('advertisement_principal_group_role_attachments')->insertOrIgnore(['principal_group_id' => $group, 'role_id' => '09820000-0000-7000-8000-000000000003']);
                DB::table('advertisement_policies')->where('id', '09820000-0000-7000-8000-000000000002')->update(['statements' => json_encode([['effect' => 'allow', 'actions' => ['principal_group_manage'], 'resource_types' => ['principal_group'], 'condition' => null], ['effect' => 'deny', 'actions' => ['principal_group_manage'], 'resource_types' => ['principal_group'], 'condition' => null]], JSON_THROW_ON_ERROR)]);
            }
            if ($case === 'missing') {
                DB::table('advertisement_principals')->where('id', (string) $principal)->delete();
            }

            try {
                $query->process($input);
                self::fail('Must reject: ' . $case);
            } catch (UnauthorizedException $exception) {
                self::assertSame('Advertisement operation is not authorized.', $exception->getMessage(), $case);
            }
        }
    }

    #[DataProvider('queries')]
    public function testAccountSwitchCannotReuseOriginalPermissionsAndReturnRestoresOriginalScope(bool $groups): void
    {
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($identity);
        [$original, $originalPrincipal] = $this->owner($identity);
        [$target, $targetPrincipal, $targetGroup] = $this->owner($identity);
        $query = $groups ? $this->app()->make(ListPrincipalGroupsInterface::class) : $this->app()->make(ListMembersInterface::class);
        $input = static fn (AccountIdentifier $account, PrincipalIdentifier $principal) => $groups ? new ListPrincipalGroupsInput($account, $principal) : new ListMembersInput($account, $principal);
        $before = array_map(static fn ($row): array => $row->toArray(), $query->process($input($original, $originalPrincipal)));
        self::assertNotSame($before, array_map(static fn ($row): array => $row->toArray(), $query->process($input($target, $targetPrincipal))));

        try {
            $query->process($input($target, $originalPrincipal));
            self::fail('Foreign principal cannot authorize target account.');
        } catch (UnauthorizedException $exception) {
            self::assertSame('Advertisement operation is not authorized.', $exception->getMessage());
        }
        DB::table('advertisement_principal_group_role_attachments')->where('principal_group_id', $targetGroup)->update(['role_id' => '09820000-0000-7000-8000-000000000004']);

        try {
            $query->process($input($target, $targetPrincipal));
            self::fail('Original Owner grant must not leak into target General grant.');
        } catch (UnauthorizedException $exception) {
            self::assertSame('Advertisement operation is not authorized.', $exception->getMessage());
        }
        self::assertSame($before, array_map(static fn ($row): array => $row->toArray(), $query->process($input($original, $originalPrincipal))));
    }

    public function testGroupsFilterForeignMembershipsAndRolesAndOrderEveryCollection(): void
    {
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        [$account, $principal, $ownerGroup] = $this->owner();
        [$foreign, $foreignPrincipal] = $this->owner();
        $foreignRole = StrTestHelper::generateUuid();
        DB::table('advertisement_roles')->insert(['id' => $foreignRole, 'account_id' => (string) $foreign, 'name' => 'Other']);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $ownerGroup, 'principal_id' => (string) $foreignPrincipal]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => $ownerGroup, 'role_id' => $foreignRole]);
        $emptyGroupIds = [StrTestHelper::generateUuid(), StrTestHelper::generateUuid()];
        foreach ($emptyGroupIds as $id) {
            DB::table('advertisement_principal_groups')->insert(['id' => $id, 'account_id' => (string) $account, 'name' => 'Default-' . $id, 'is_default' => true, 'created_at' => '2020-01-01 00:00:00']);
        }
        sort($emptyGroupIds);
        $result = $this->app()->make(ListPrincipalGroupsInterface::class)->process(new ListPrincipalGroupsInput($account, $principal));
        self::assertSame([...$emptyGroupIds, $ownerGroup], array_map(static fn ($group): string => $group->principalGroupIdentifier(), $result));
        self::assertSame([], $result[0]->toArray()['members']);
        self::assertSame([], $result[0]->toArray()['roleIdentifiers']);
        self::assertNull($result[0]->toArray()['description']);
        self::assertTrue($result[0]->toArray()['isDefault']);
        self::assertSame(['09820000-0000-7000-8000-000000000003'], $result[2]->toArray()['roleIdentifiers']);
        self::assertSame([(string) $principal], array_map(static fn ($member): string => $member->principalIdentifier(), $result[2]->members()));
    }

    #[DataProvider('queries')]
    public function testEmptyReadProjectionReturnsArrayWithoutCreatingData(bool $groups): void
    {
        $principal = AdvertisementPrincipalTestData::create()->principal;
        $principalRepository = Mockery::mock(PrincipalRepositoryInterface::class);
        $principalRepository->shouldReceive('findById')->once()->with($principal->principalIdentifier())->andReturn($principal);
        $policyEvaluator = Mockery::mock(PolicyEvaluatorInterface::class);
        $policyEvaluator->shouldReceive('evaluate')->once()->andReturnTrue();
        $this->app()->instance(PrincipalRepositoryInterface::class, $principalRepository);
        $this->app()->instance(PolicyEvaluatorInterface::class, $policyEvaluator);
        $membership = Mockery::mock(AccountMembershipServiceInterface::class);
        $membership->shouldReceive('belongsToActiveAccount')->once()->andReturnTrue();
        $this->app()->instance(AccountMembershipServiceInterface::class, $membership);
        $query = $groups ? $this->app()->make(ListPrincipalGroupsInterface::class) : $this->app()->make(ListMembersInterface::class);
        $input = $groups ? new ListPrincipalGroupsInput($principal->accountIdentifier(), $principal->principalIdentifier()) : new ListMembersInput($principal->accountIdentifier(), $principal->principalIdentifier());
        self::assertSame([], $query->process($input));
        foreach (['advertisement_principals', 'advertisement_principal_groups', 'advertisement_principal_group_memberships'] as $table) {
            self::assertSame(0, DB::table($table)->count());
        }
    }

    /** @return array<string, array{bool, string}> */
    public static function inaccessibleOperators(): array
    {
        $cases = [];
        foreach ([true, false] as $groups) {
            foreach (['individual', 'suspended_account', 'forced_account', 'suspended_member', 'forced_member', 'no_direct_membership'] as $case) {
                $cases[($groups ? 'groups-' : 'members-') . $case] = [$groups, $case];
            }
        }

        return $cases;
    }

    #[DataProvider('inaccessibleOperators')]
    public function testRequiresActiveCorporationAndActiveDirectMembership(bool $groups, string $case): void
    {
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        [$account, $principal] = $this->owner();
        $query = $groups ? $this->app()->make(ListPrincipalGroupsInterface::class) : $this->app()->make(ListMembersInterface::class);
        $input = $groups ? new ListPrincipalGroupsInput($account, $principal) : new ListMembersInput($account, $principal);
        self::assertCount(1, $query->process($input));
        match ($case) {
            'individual' => DB::table('accounts')->where('id', (string) $account)->update(['type' => 'individual']),
            'suspended_account', 'forced_account' => DB::table('accounts')->where('id', (string) $account)->update(['status' => $case === 'suspended_account' ? 'suspended' : 'forced_stop']),
            'suspended_member', 'forced_member' => DB::table('account_principals')->where('account_id', (string) $account)->update(['status' => $case === 'suspended_member' ? 'suspended' : 'forced_stop']),
            'no_direct_membership' => DB::table('account_principal_group_memberships')->delete(),
            default => self::fail('Unknown operator scenario.'),
        };
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    public function testCandidatesContainAllEnrolledStatusesButNotForeignOrUnenrolledIdentities(): void
    {
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        [$account, $principal] = $this->owner();
        $this->owner();
        $expected = [(string) $principal => 'active'];
        foreach (['active', 'suspended', 'forced_stop'] as $status) {
            $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
            CreateIdentity::create($identity, ['email' => $status . '@example.com']);
            $id = StrTestHelper::generateUuid();
            $expected[$id] = $status;
            DB::table('advertisement_principals')->insert(['id' => $id, 'account_id' => (string) $account, 'identity_id' => (string) $identity, 'status' => $status]);
        }
        CreateIdentity::create(new IdentityIdentifier(StrTestHelper::generateUuid()), ['email' => 'unenrolled@example.com']);
        ksort($expected);
        $before = DB::table('advertisement_principals')->count();
        $result = array_map(static fn ($member): array => $member->toArray(), $this->app()->make(ListMembersInterface::class)->process(new ListMembersInput($account, $principal)));
        self::assertSame(array_keys($expected), array_column($result, 'principalIdentifier'));
        self::assertSame(array_values($expected), array_column($result, 'status'));
        self::assertSame($before, DB::table('advertisement_principals')->count());
        self::assertCount(4, $result);
    }
}
