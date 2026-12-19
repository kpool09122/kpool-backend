<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Advertisement\Principal\Application\Exception\SystemRoleNotFoundException;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInput;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInterface;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementOutput;
use Source\Advertisement\Principal\Domain\Exception\PrincipalAlreadyExistsException;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class ActivateAdvertisementTest extends TestCase
{
    public function testOwnerAlsoReceivesOwnerGroup(): void
    {
        [$identity, $account, $groupId] = $this->member();
        $roleId = StrTestHelper::generateUuid();
        DB::table('account_roles')->insert(['id' => $roleId, 'name' => 'Owner', 'account_id' => null]);
        DB::table('account_principal_group_role_attachments')->insert(['principal_group_id' => $groupId, 'role_id' => $roleId]);
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $output = new ActivateAdvertisementOutput();
        $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($identity, $account), $output);
        self::assertSame(['Administrator', 'Default', 'Owners'], DB::table('advertisement_principal_groups')->orderBy('name')->pluck('name')->all());
        self::assertSame(3, DB::table('advertisement_principal_group_memberships')->count());
    }

    public function testCreatesOnlyGeneralMembership(): void
    {
        [$identity, $account] = $this->member();
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $output = new ActivateAdvertisementOutput();
        $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($identity, $account), $output);
        $response = $output->toArray();
        self::assertArrayHasKey('identityIdentifier', $response);
        self::assertSame((string) $identity, $response['identityIdentifier'] ?? null);
        self::assertSame(['Administrator', 'Default'], DB::table('advertisement_principal_groups')->orderBy('name')->pluck('name')->all());
        self::assertSame(1, DB::table('advertisement_principal_group_memberships')->count());
        self::assertSame(['Administrator', 'General'], DB::table('advertisement_roles')->whereIn('id', DB::table('advertisement_principal_group_role_attachments')->select('role_id'))->orderBy('name')->pluck('name')->all());
    }

    public function testDuplicateDoesNotRestoreStatusOrMembership(): void
    {
        [$identity, $account] = $this->member();
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $useCase = $this->app()->make(ActivateAdvertisementInterface::class);
        $input = new ActivateAdvertisementInput($identity, $account);
        $useCase->process($input, new ActivateAdvertisementOutput());
        DB::table('advertisement_principals')->update(['status' => 'forced_stop']);
        DB::table('advertisement_principal_group_memberships')->delete();

        try {
            $useCase->process($input, new ActivateAdvertisementOutput());
            self::fail('Duplicate enrollment must not restore privileges.');
        } catch (PrincipalAlreadyExistsException) {
            self::assertSame('forced_stop', DB::table('advertisement_principals')->value('status'));
            self::assertSame(0, DB::table('advertisement_principal_group_memberships')->count());
        }
    }

    public function testRejectsIdentityWithoutMembershipBeforeWriting(): void
    {
        [$identity, $account] = $this->member();
        $other = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($other, ['email' => 'other@example.com']);

        try {
            $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($other, $account), new ActivateAdvertisementOutput());
            self::fail('An unrelated identity must not enroll.');
        } catch (AccountMembershipRequiredException) {
            self::assertSame(0, DB::table('advertisement_principals')->count());
            self::assertSame(0, DB::table('advertisement_principal_groups')->count());
        }
    }

    public function testLateInitializationFailureRollsBackPrincipalAndInitialGroupTogether(): void
    {
        [$identity, $account, $groupId] = $this->member();
        $roleId = StrTestHelper::generateUuid();
        DB::table('account_roles')->insert(['id' => $roleId, 'name' => 'Owner', 'account_id' => null]);
        DB::table('account_principal_group_role_attachments')->insert(['principal_group_id' => $groupId, 'role_id' => $roleId]);
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        DB::table('advertisement_role_policy_attachments')->where('role_id', '09820000-0000-7000-8000-000000000003')->delete();
        DB::table('advertisement_roles')->where('name', 'Owner')->delete();

        try {
            DB::transaction(function () use ($identity, $account): void {
                try {
                    $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($identity, $account), new ActivateAdvertisementOutput());
                    self::fail('Missing Owner role must fail enrollment.');
                } catch (SystemRoleNotFoundException $exception) {
                    self::assertSame(1, DB::table('advertisement_principals')->count());
                    self::assertSame(1, DB::table('advertisement_principal_group_memberships')->count());

                    throw $exception;
                }
            });
        } catch (SystemRoleNotFoundException) {
            self::assertSame(0, DB::table('advertisement_principals')->count());
            self::assertSame(0, DB::table('advertisement_principal_groups')->count());
            self::assertSame(0, DB::table('advertisement_principal_group_memberships')->count());
        }
    }

    public function testReusesDefaultAndOwnersGroupsWithoutReplacingExistingMemberships(): void
    {
        [$owner, $account, $groupId] = $this->member();
        $roleId = StrTestHelper::generateUuid();
        DB::table('account_roles')->insert(['id' => $roleId, 'name' => 'Owner', 'account_id' => null]);
        DB::table('account_principal_group_role_attachments')->insert(['principal_group_id' => $groupId, 'role_id' => $roleId]);
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $useCase = $this->app()->make(ActivateAdvertisementInterface::class);
        $useCase->process(new ActivateAdvertisementInput($owner, $account), new ActivateAdvertisementOutput());
        $groups = DB::table('advertisement_principal_groups')->orderBy('id')->pluck('id')->all();
        $secondOwner = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($secondOwner, ['email' => 'second-owner@example.com']);
        $principalId = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $principalId, 'identity_id' => (string) $secondOwner, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_id' => $principalId, 'principal_group_id' => $groupId]);
        $useCase->process(new ActivateAdvertisementInput($secondOwner, $account), new ActivateAdvertisementOutput());
        self::assertSame($groups, DB::table('advertisement_principal_groups')->orderBy('id')->pluck('id')->all());
        self::assertSame(6, DB::table('advertisement_principal_group_memberships')->count());
        self::assertSame(3, DB::table('advertisement_principal_group_role_attachments')->count());
        self::assertSame(['Administrator', 'General', 'Owner'], DB::table('advertisement_roles')->whereIn('id', DB::table('advertisement_principal_group_role_attachments')->select('role_id'))->orderBy('name')->pluck('name')->all());
        DB::table('account_principal_group_role_attachments')->delete();
        $member = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($member, ['email' => 'member@example.com']);
        $memberId = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $memberId, 'identity_id' => (string) $member, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_id' => $memberId, 'principal_group_id' => $groupId]);
        $output = new ActivateAdvertisementOutput();
        $useCase->process(new ActivateAdvertisementInput($member, $account), $output);
        $response = $output->toArray();
        self::assertArrayHasKey('principalIdentifier', $response);
        $memberGroups = DB::table('advertisement_principal_groups')->whereIn('id', DB::table('advertisement_principal_group_memberships')->where('principal_id', $response['principalIdentifier'] ?? null)->select('principal_group_id'))->pluck('name')->all();
        self::assertSame(['Default'], $memberGroups);
        self::assertSame(7, DB::table('advertisement_principal_group_memberships')->count());
    }

    public function testAllExistingStatusesConflictWithoutChangingPermissions(): void
    {
        [$identity, $account] = $this->member();
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $useCase = $this->app()->make(ActivateAdvertisementInterface::class);
        $input = new ActivateAdvertisementInput($identity, $account);
        $useCase->process($input, new ActivateAdvertisementOutput());
        $groups = DB::table('advertisement_principal_groups')->get()->all();
        $roles = DB::table('advertisement_principal_group_role_attachments')->get()->all();
        foreach (['active', 'suspended', 'forced_stop'] as $status) {
            DB::table('advertisement_principals')->update(['status' => $status]);

            try {
                $useCase->process($input, new ActivateAdvertisementOutput());
                self::fail('Existing Principal must conflict.');
            } catch (PrincipalAlreadyExistsException) {
                self::assertSame($status, DB::table('advertisement_principals')->value('status'));
                self::assertSame(1, DB::table('advertisement_principals')->count());
                self::assertEquals($groups, DB::table('advertisement_principal_groups')->get()->all());
                self::assertEquals($roles, DB::table('advertisement_principal_group_role_attachments')->get()->all());
                self::assertSame(1, DB::table('advertisement_principal_group_memberships')->count());
            }
        }
    }

    public function testRejectsIneligibleAccountsBeforeAnyWrite(): void
    {
        [$identity, $account] = $this->member();
        $useCase = $this->app()->make(ActivateAdvertisementInterface::class);
        foreach (['individual', null, 'corporation'] as $type) {
            DB::table('accounts')->where('id', (string) $account)->update(['type' => $type]);
            foreach (['active', 'suspended', 'forced_stop'] as $accountStatus) {
                DB::table('accounts')->where('id', (string) $account)->update(['status' => $accountStatus]);
                foreach (['active', 'suspended', 'forced_stop'] as $principalStatus) {
                    if ($type === 'corporation' && $accountStatus === 'active' && $principalStatus === 'active') {
                        continue;
                    }
                    DB::table('account_principals')->update(['status' => $principalStatus]);

                    try {
                        $useCase->process(new ActivateAdvertisementInput($identity, $account), new ActivateAdvertisementOutput());
                        self::fail('Ineligible caller must not enroll.');
                    } catch (AccountMembershipRequiredException) {
                        self::assertSame(0, DB::table('advertisement_principals')->count());
                        self::assertSame(0, DB::table('advertisement_principal_groups')->count());
                    }
                }
            }
        }
    }

    /** @return array{IdentityIdentifier, AccountIdentifier, string} */
    private function member(): array
    {
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($identity);
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        $principalId = StrTestHelper::generateUuid();
        $groupId = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $principalId, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_groups')->insert(['id' => $groupId, 'account_id' => (string) $account, 'name' => 'General', 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_group_id' => $groupId, 'principal_id' => $principalId]);

        return [$identity, $account, $groupId];
    }
}
