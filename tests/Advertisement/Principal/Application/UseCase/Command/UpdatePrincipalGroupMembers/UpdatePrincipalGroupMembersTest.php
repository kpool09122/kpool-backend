<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageOutput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Principal\Application\Exception\CannotRemoveLastAdvertisementAdministratorException;
use Source\Advertisement\Principal\Application\Exception\PrincipalGroupNotFoundException;
use Source\Advertisement\Principal\Application\Exception\PrincipalNotFoundException;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\PrincipalGroupMembers;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\PrincipalStatusUpdate;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembersInput;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembersInterface;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembersOutput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\Exception\PrincipalStatusChangeForbiddenException;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalGroupIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;
use Throwable;

#[Group('useDb')]
class UpdatePrincipalGroupMembersTest extends TestCase
{
    public function testOwnersCanAssignAdministratorAndSnapshotReflectsImageGrantsWithoutGrantingGroupManagement(): void
    {
        Storage::fake('advertisement-images');
        $owner = AdvertisementImageTestData::create(Role::OWNER);
        $member = AdvertisementImageTestData::create(Role::GENERAL, $owner->account);
        $groupId = DB::table('advertisement_principal_groups')->where('account_id', (string) $owner->account)->where('name', PrincipalGroup::ADMINISTRATOR_GROUP_NAME)->value('id');
        self::assertIsString($groupId);
        $administrator = new PrincipalGroupIdentifier($groupId);
        $manage = $this->app()->make(UpdatePrincipalGroupMembersInterface::class);
        DB::transaction(fn () => $manage->process(new UpdatePrincipalGroupMembersInput($owner->account, $owner->principal, [new PrincipalGroupMembers($administrator, [$owner->principal, $member->principal])], []), new UpdatePrincipalGroupMembersOutput()));
        $identityId = DB::table('advertisement_principals')->where('id', (string) $member->principal)->value('identity_id');
        self::assertIsString($identityId);
        $identity = new IdentityIdentifier($identityId);
        $snapshot = $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $member->account))->toArray();
        $actions = [];
        foreach ($snapshot['policies'] as $policy) {
            foreach ($policy['statements'] as $statement) {
                array_push($actions, ...$statement['actions']);
            }
        }
        self::assertContains('image_read', $actions);
        self::assertContains('image_upload', $actions);
        self::assertNotContains('principal_group_manage', $actions);
        $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($owner->account, $owner->principal, AdvertisementImageTestData::encodedImage()), new UploadImageOutput());
        $query = $this->app()->make(ListImagesInterface::class);
        $input = new ListImagesInput($member->account, $member->principal);
        self::assertCount(1, $query->process($input)->toArray()['images']);

        try {
            $manage->process(new UpdatePrincipalGroupMembersInput($member->account, $member->principal, [new PrincipalGroupMembers($administrator, [])], []), new UpdatePrincipalGroupMembersOutput());
            self::fail('Administrator does not grant group management.');
        } catch (UnauthorizedException) {
            $this->addToAssertionCount(1);
        }
        $manage->process(new UpdatePrincipalGroupMembersInput($owner->account, $owner->principal, [new PrincipalGroupMembers($administrator, [$owner->principal])], []), new UpdatePrincipalGroupMembersOutput());
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    public function testTransfersManagementAndSuspendsPreviousManagerInOneUpdate(): void
    {
        [$account, $old, $next, $group] = $this->fixture();
        $output = new UpdatePrincipalGroupMembersOutput();
        DB::transaction(fn () => $this->app()->make(UpdatePrincipalGroupMembersInterface::class)->process(
            new UpdatePrincipalGroupMembersInput($account, $old, [new PrincipalGroupMembers($group, [$next])], [new PrincipalStatusUpdate($old, PrincipalStatus::SUSPENDED)]),
            $output,
        ));
        self::assertSame([(string) $next], DB::table('advertisement_principal_group_memberships')->pluck('principal_id')->all());
        self::assertSame('suspended', DB::table('advertisement_principals')->where('id', (string) $old)->value('status'));
        self::assertSame('active', DB::table('advertisement_principals')->where('id', (string) $next)->value('status'));
        self::assertSame([['principalIdentifier' => (string) $old, 'status' => 'suspended']], $output->toArray()['principalStatuses']);
    }

    /** @return array{AccountIdentifier, PrincipalIdentifier, PrincipalIdentifier, PrincipalGroupIdentifier} */
    private function fixture(): array
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $old = $this->member($account);
        $next = $this->member($account);
        $group = new PrincipalGroupIdentifier(StrTestHelper::generateUuid());
        DB::table('advertisement_principal_groups')->insert(['id' => (string) $group, 'account_id' => (string) $account, 'name' => 'Managers', 'is_default' => false]);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => (string) $group, 'principal_id' => (string) $old]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => (string) $group, 'role_id' => '09820000-0000-7000-8000-000000000003']);

        return [$account, $old, $next, $group];
    }

    public function testResumingSuccessorAndClearingOnlySpecifiedGroupPreservesOtherGroups(): void
    {
        [$account, $old, $next, $owners] = $this->fixture();
        DB::table('advertisement_principals')->where('id', (string) $next)->update(['status' => 'suspended']);
        $default = new PrincipalGroupIdentifier(StrTestHelper::generateUuid());
        $omitted = new PrincipalGroupIdentifier(StrTestHelper::generateUuid());
        foreach ([$default, $omitted] as $group) {
            DB::table('advertisement_principal_groups')->insert(['id' => (string) $group, 'account_id' => (string) $account, 'name' => 'Default-' . (string) $group, 'is_default' => true]);
            DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => (string) $group, 'principal_id' => (string) $old]);
        }
        $output = new UpdatePrincipalGroupMembersOutput();
        DB::transaction(fn () => $this->app()->make(UpdatePrincipalGroupMembersInterface::class)->process(new UpdatePrincipalGroupMembersInput(
            $account,
            $old,
            [new PrincipalGroupMembers($owners, [$next]), new PrincipalGroupMembers($default, [])],
            [new PrincipalStatusUpdate($next, PrincipalStatus::ACTIVE), new PrincipalStatusUpdate($old, PrincipalStatus::SUSPENDED)],
        ), $output));
        self::assertSame([(string) $next], DB::table('advertisement_principal_group_memberships')->where('principal_group_id', (string) $owners)->pluck('principal_id')->all());
        self::assertSame([], DB::table('advertisement_principal_group_memberships')->where('principal_group_id', (string) $default)->pluck('principal_id')->all());
        self::assertSame([(string) $old], DB::table('advertisement_principal_group_memberships')->where('principal_group_id', (string) $omitted)->pluck('principal_id')->all());
        self::assertSame('active', DB::table('advertisement_principals')->where('id', (string) $next)->value('status'));
        self::assertSame('suspended', DB::table('advertisement_principals')->where('id', (string) $old)->value('status'));
    }

    public function testStatusOnlyUpdatePreservesUnspecifiedGroupsAndPrincipals(): void
    {
        [$account, $old, $next, $group] = $this->fixture();
        $output = new UpdatePrincipalGroupMembersOutput();
        $this->app()->make(UpdatePrincipalGroupMembersInterface::class)->process(new UpdatePrincipalGroupMembersInput($account, $old, [], [new PrincipalStatusUpdate($next, PrincipalStatus::SUSPENDED)]), $output);
        self::assertSame([(string) $old], DB::table('advertisement_principal_group_memberships')->pluck('principal_id')->all());
        self::assertSame('active', DB::table('advertisement_principals')->where('id', (string) $old)->value('status'));
        self::assertSame([], $output->toArray()['principalGroups']);
        self::assertSame('suspended', DB::table('advertisement_principals')->where('id', (string) $next)->value('status'));
    }

    /** @return array<string, array{string, class-string<Throwable>}> */
    public static function rejectedChanges(): array
    {
        return [
            'remove last manager' => ['remove', CannotRemoveLastAdvertisementAdministratorException::class],
            'suspend last manager' => ['suspend', CannotRemoveLastAdvertisementAdministratorException::class],
            'unreachable successor' => ['unreachable', CannotRemoveLastAdvertisementAdministratorException::class],
            'suspended successor' => ['suspended_successor', CannotRemoveLastAdvertisementAdministratorException::class],
            'deny successor' => ['deny_successor', CannotRemoveLastAdvertisementAdministratorException::class],
            'duplicate group' => ['duplicate_group', InvalidArgumentException::class],
            'duplicate member' => ['duplicate_member', InvalidArgumentException::class],
            'duplicate status' => ['duplicate_status', InvalidArgumentException::class],
            'missing group' => ['missing_group', PrincipalGroupNotFoundException::class],
            'missing principal' => ['missing_principal', PrincipalNotFoundException::class],
            'foreign group' => ['foreign_group', PrincipalGroupNotFoundException::class],
            'foreign principal' => ['foreign_principal', PrincipalNotFoundException::class],
            'forced stop' => ['forced_stop', PrincipalStatusChangeForbiddenException::class],
            'restore forced stop' => ['restore_forced_stop', PrincipalStatusChangeForbiddenException::class],
            'individual account' => ['individual', UnauthorizedException::class],
            'stopped account' => ['stopped_account', UnauthorizedException::class],
            'forced operator' => ['forced_operator', UnauthorizedException::class],
            'missing operator' => ['missing_operator', UnauthorizedException::class],
            'removed direct operator' => ['removed_operator', UnauthorizedException::class],
            'removed direct target' => ['removed_target', PrincipalNotFoundException::class],
            'missing status target' => ['missing_status', PrincipalNotFoundException::class],
            'no grant' => ['no_grant', UnauthorizedException::class],
            'deny operator' => ['deny_operator', UnauthorizedException::class],
            'suspended operator' => ['suspended_operator', UnauthorizedException::class],
            'unreachable operator' => ['unreachable_operator', UnauthorizedException::class],
            'wrong effective account' => ['foreign_operator', UnauthorizedException::class],
        ];
    }

    /** @param class-string<Throwable> $exception */
    #[DataProvider('rejectedChanges')]
    public function testRejectsInvalidFinalStateWithoutAnyWrites(string $scenario, string $exception): void
    {
        [$account, $old, $next, $group] = $this->fixture();
        $groups = [new PrincipalGroupMembers($group, [$next])];
        $statuses = [];
        switch ($scenario) {
            case 'individual': DB::table('accounts')->where('id', (string) $account)->update(['type' => 'individual']);

                break;
            case 'stopped_account': DB::table('accounts')->where('id', (string) $account)->update(['status' => 'suspended']);

                break;
            case 'forced_operator': DB::table('advertisement_principals')->where('id', (string) $old)->update(['status' => 'forced_stop']);

                break;
            case 'missing_operator': DB::table('advertisement_principals')->where('id', (string) $old)->delete();

                break;
            case 'removed_operator':
            case 'removed_target':
                $identity = DB::table('advertisement_principals')->where('id', (string) ($scenario === 'removed_operator' ? $old : $next))->value('identity_id');
                $accountPrincipal = DB::table('account_principals')->where('identity_id', $identity)->value('id');
                DB::table('account_principal_group_memberships')->where('principal_id', $accountPrincipal)->delete();

                break;
            case 'missing_status': $statuses = [new PrincipalStatusUpdate(new PrincipalIdentifier(StrTestHelper::generateUuid()), PrincipalStatus::SUSPENDED)];

                break;
            case 'remove': $groups = [new PrincipalGroupMembers($group, [])];

                break;
            case 'suspend': $groups = [];
                $statuses = [new PrincipalStatusUpdate($old, PrincipalStatus::SUSPENDED)];

                break;
            case 'unreachable': DB::table('account_principals')->where('identity_id', DB::table('advertisement_principals')->where('id', (string) $next)->value('identity_id'))->update(['status' => 'suspended']);

                break;
            case 'suspended_successor': DB::table('advertisement_principals')->where('id', (string) $next)->update(['status' => 'suspended']);

                break;
            case 'deny_successor': $this->deny($account, $next);

                break;
            case 'duplicate_group': $groups[] = $groups[0];

                break;
            case 'duplicate_member': $groups = [new PrincipalGroupMembers($group, [$next, $next])];

                break;
            case 'duplicate_status': $statuses = [new PrincipalStatusUpdate($next, PrincipalStatus::SUSPENDED), new PrincipalStatusUpdate($next, PrincipalStatus::ACTIVE)];

                break;
            case 'missing_group': $groups = [new PrincipalGroupMembers(new PrincipalGroupIdentifier(StrTestHelper::generateUuid()), [])];

                break;
            case 'missing_principal': $groups = [new PrincipalGroupMembers($group, [new PrincipalIdentifier(StrTestHelper::generateUuid())])];

                break;
            case 'foreign_group':
            case 'foreign_principal':
            case 'foreign_operator':
                $other = new AccountIdentifier(StrTestHelper::generateUuid());
                CreateAccount::create((string) $other);
                if ($scenario === 'foreign_group') {
                    DB::table('advertisement_principal_groups')->insert(['id' => (string) ($foreignGroup = new PrincipalGroupIdentifier(StrTestHelper::generateUuid())), 'account_id' => (string) $other, 'name' => 'Foreign', 'is_default' => false]);
                    $groups = [new PrincipalGroupMembers($foreignGroup, [])];
                } elseif ($scenario === 'foreign_operator') {
                    $account = $other;
                } else {
                    DB::table('advertisement_principals')->where('id', (string) $next)->update(['account_id' => (string) $other]);
                }

                break;
            case 'forced_stop': $statuses = [new PrincipalStatusUpdate($next, PrincipalStatus::FORCED_STOP)];

                break;
            case 'restore_forced_stop': DB::table('advertisement_principals')->where('id', (string) $next)->update(['status' => 'forced_stop']);
                $statuses = [new PrincipalStatusUpdate($next, PrincipalStatus::ACTIVE)];

                break;
            case 'no_grant': DB::table('advertisement_principal_group_memberships')->delete();

                break;
            case 'deny_operator': $this->deny($account, $old);

                break;
            case 'suspended_operator': DB::table('advertisement_principals')->where('id', (string) $old)->update(['status' => 'suspended']);

                break;
            case 'unreachable_operator': DB::table('account_principals')->update(['status' => 'suspended']);

                break;
        }
        $before = DB::table('advertisement_principal_group_memberships')->orderBy('principal_id')->get()->toJson();
        $beforeStatuses = DB::table('advertisement_principals')->orderBy('id')->get()->toJson();

        try {
            DB::transaction(fn () => $this->app()->make(UpdatePrincipalGroupMembersInterface::class)->process(new UpdatePrincipalGroupMembersInput($account, $old, $groups, $statuses), new UpdatePrincipalGroupMembersOutput()));
            self::fail('Invalid update must be rejected.');
        } catch (Throwable $e) {
            self::assertInstanceOf($exception, $e);
            self::assertSame($before, DB::table('advertisement_principal_group_memberships')->orderBy('principal_id')->get()->toJson());
            self::assertSame($beforeStatuses, DB::table('advertisement_principals')->orderBy('id')->get()->toJson());
        }
    }

    public function testSameForcedStopStatusCanBeResent(): void
    {
        [$account, $old, $next] = $this->fixture();
        DB::table('advertisement_principals')->where('id', (string) $next)->update(['status' => 'forced_stop']);
        $output = new UpdatePrincipalGroupMembersOutput();
        $this->app()->make(UpdatePrincipalGroupMembersInterface::class)->process(new UpdatePrincipalGroupMembersInput($account, $old, [], [new PrincipalStatusUpdate($next, PrincipalStatus::FORCED_STOP)]), $output);
        self::assertSame('forced_stop', $output->toArray()['principalStatuses'][0]['status']);
    }

    public function testPersistenceFailureAfterMembershipWriteRollsBackEntireUpdate(): void
    {
        [$account, $old, $next, $group] = $this->fixture();
        $failure = new RuntimeException('Injected late write failure');
        $wroteGroup = false;
        DB::listen(function (QueryExecuted $query) use ($next, $failure, &$wroteGroup): void {
            if (str_starts_with($query->sql, 'update "advertisement_principals"')) {
                self::assertSame([(string) $next], DB::table('advertisement_principal_group_memberships')->pluck('principal_id')->all());
                $wroteGroup = true;

                throw $failure;
            }
        });

        try {
            DB::transaction(fn () => $this->app()->make(UpdatePrincipalGroupMembersInterface::class)->process(new UpdatePrincipalGroupMembersInput($account, $old, [new PrincipalGroupMembers($group, [$next])], [new PrincipalStatusUpdate($old, PrincipalStatus::SUSPENDED)]), new UpdatePrincipalGroupMembersOutput()));
            self::fail('Injected failure must propagate.');
        } catch (RuntimeException $e) {
            self::assertSame($failure, $e);
            self::assertTrue($wroteGroup);
            self::assertSame([(string) $old], DB::table('advertisement_principal_group_memberships')->pluck('principal_id')->all());
            self::assertSame('active', DB::table('advertisement_principals')->where('id', (string) $old)->value('status'));
        }
    }

    private function deny(AccountIdentifier $account, PrincipalIdentifier $principal): void
    {
        $policy = StrTestHelper::generateUuid();
        $role = StrTestHelper::generateUuid();
        $group = StrTestHelper::generateUuid();
        DB::table('advertisement_policies')->insert(['id' => $policy, 'name' => 'Deny management', 'account_id' => (string) $account, 'statements' => json_encode([['effect' => 'deny', 'actions' => ['principal_group_manage'], 'resource_types' => ['principal_group'], 'condition' => null]], JSON_THROW_ON_ERROR)]);
        DB::table('advertisement_roles')->insert(['id' => $role, 'name' => 'Deny', 'account_id' => (string) $account]);
        DB::table('advertisement_role_policy_attachments')->insert(['role_id' => $role, 'policy_id' => $policy]);
        DB::table('advertisement_principal_groups')->insert(['id' => $group, 'name' => 'Deny', 'account_id' => (string) $account, 'is_default' => false]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => $group, 'role_id' => $role]);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $group, 'principal_id' => (string) $principal]);
    }

    private function member(AccountIdentifier $account): PrincipalIdentifier
    {
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($identity, ['email' => (string) $identity . '@example.com']);
        $accountPrincipal = StrTestHelper::generateUuid();
        $accountGroup = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $accountPrincipal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_groups')->insert(['id' => $accountGroup, 'account_id' => (string) $account, 'name' => 'Members', 'is_default' => false]);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_group_id' => $accountGroup, 'principal_id' => $accountPrincipal]);
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        DB::table('advertisement_principals')->insert(['id' => (string) $principal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);

        return $principal;
    }
}
