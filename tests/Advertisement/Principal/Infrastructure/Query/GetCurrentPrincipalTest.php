<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Query;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInput;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInterface;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementOutput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Shared\Domain\Exception\PrincipalNotFoundException;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class GetCurrentPrincipalTest extends TestCase
{
    public function testEligibleButUnenrolledPrincipalIsNotFound(): void
    {
        [$identity, $account] = $this->member();
        $this->expectException(PrincipalNotFoundException::class);
        $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $account));
    }

    public function testIneligibleCallerIsForbiddenRatherThanNotFound(): void
    {
        [$identity, $account] = $this->member();
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(AccountMembershipRequiredException::class);
        $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $account));
    }

    public function testSnapshotIsFreshScopedAndAvailableDuringSuspensionWithoutRestoringAccess(): void
    {
        [$identity, $account] = $this->member();
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($identity, $account), new ActivateAdvertisementOutput());
        $query = $this->app()->make(GetCurrentPrincipalInterface::class);
        self::assertSame($query, $this->app()->make(GetCurrentPrincipalInterface::class));
        $input = new GetCurrentPrincipalInput($identity, $account);
        $result = $query->process($input)->toArray();
        self::assertSame((string) $identity, $result['identityIdentifier']);
        self::assertSame(DB::table('advertisement_principals')->value('id'), $result['principalIdentifier']);
        self::assertSame('active', $result['status']);
        self::assertSame([['effect' => 'allow', 'actions' => ['principal_group_read'], 'resourceTypes' => ['principal_group'], 'condition' => null]], $result['policies'][0]['statements']);
        foreach (['suspended', 'forced_stop'] as $status) {
            DB::table('accounts')->update(['status' => $status]);
            DB::table('account_principals')->update(['status' => $status]);
            DB::table('advertisement_principals')->update(['status' => $status]);
            $stopped = $query->process($input)->toArray();
            self::assertSame($status, $stopped['status']);
            self::assertSame($result['policies'], $stopped['policies']);
            self::assertSame($status, DB::table('advertisement_principals')->value('status'));
        }
        $foreign = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $foreign, ['type' => 'corporation']);
        foreach (['advertisement_principal_groups', 'advertisement_roles', 'advertisement_policies'] as $table) {
            DB::table($table)->update(['account_id' => (string) $foreign]);
            $foreignSnapshot = $query->process($input)->toArray();
            self::assertSame([], $foreignSnapshot['policies']);
            DB::table($table)->update(['account_id' => $table === 'advertisement_principal_groups' ? (string) $account : null]);
        }
        $role = DB::table('advertisement_roles')->where('name', 'General')->value('id');
        $duplicateGroup = StrTestHelper::generateUuid();
        DB::table('advertisement_principal_groups')->insert(['id' => $duplicateGroup, 'account_id' => (string) $account, 'name' => 'Another']);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $duplicateGroup, 'principal_id' => $result['principalIdentifier']]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => $duplicateGroup, 'role_id' => $role]);
        self::assertCount(1, $query->process($input)->toArray()['policies']);
        $clause = ['key' => 'resource:accountId', 'operator' => 'in', 'value' => [(string) $account]];
        DB::table('advertisement_policies')->update(['statements' => json_encode([['effect' => 'deny', 'actions' => ['principal_group_read'], 'resource_types' => ['principal_group'], 'condition' => [$clause]]], JSON_THROW_ON_ERROR)]);
        $denied = $query->process($input)->toArray();
        self::assertSame('deny', $denied['policies'][0]['statements'][0]['effect']);
        self::assertSame(['clauses' => [['field' => 'resource:accountId', 'operator' => 'in', 'value' => [(string) $account]]]], $denied['policies'][0]['statements'][0]['condition']);
        DB::table('advertisement_principal_group_role_attachments')->delete();
        self::assertSame([], $query->process($input)->toArray()['policies']);
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(AccountMembershipRequiredException::class);
        $query->process($input);
    }

    public function testAccountSwitchAndOtherIdentityNeverExposeAnotherPrincipal(): void
    {
        [$identity, $account] = $this->member();
        $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
        $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($identity, $account), new ActivateAdvertisementOutput());
        $otherAccount = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $otherAccount, ['type' => 'corporation']);
        $this->membership($identity, $otherAccount);
        $query = $this->app()->make(GetCurrentPrincipalInterface::class);

        try {
            $query->process(new GetCurrentPrincipalInput($identity, $otherAccount));
            self::fail('Switching to an unenrolled account must not reuse the previous principal.');
        } catch (PrincipalNotFoundException) {
            self::assertSame(1, DB::table('advertisement_principals')->count());
        }
        $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($identity, $otherAccount), new ActivateAdvertisementOutput());
        $input = new GetCurrentPrincipalInput($identity, $account);
        $otherInput = new GetCurrentPrincipalInput($identity, $otherAccount);
        self::assertNotSame($query->process($input)->principalIdentifier, $query->process($otherInput)->principalIdentifier);
        self::assertSame(1, $query->process($input)->accountPrincipalCount);
        $otherIdentity = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($otherIdentity, ['email' => 'another@example.com']);
        $this->membership($otherIdentity, $account);
        $otherIdentityInput = new GetCurrentPrincipalInput($otherIdentity, $account);

        try {
            $query->process($otherIdentityInput);
            self::fail('An unenrolled member must not reuse another identity’s principal.');
        } catch (PrincipalNotFoundException) {
            self::assertSame(1, $query->process($input)->accountPrincipalCount);
        }
        $this->app()->make(ActivateAdvertisementInterface::class)->process(new ActivateAdvertisementInput($otherIdentity, $account), new ActivateAdvertisementOutput());
        DB::table('advertisement_principals')->where('identity_id', (string) $otherIdentity)->update(['status' => 'suspended']);
        self::assertSame(2, $query->process($input)->accountPrincipalCount);
        self::assertSame(1, $query->process($otherInput)->accountPrincipalCount);
    }

    /** @return array{IdentityIdentifier, AccountIdentifier} */
    private function member(): array
    {
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($identity);
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        $this->membership($identity, $account);

        return [$identity, $account];
    }

    private function membership(IdentityIdentifier $identity, AccountIdentifier $account): void
    {
        $principal = StrTestHelper::generateUuid();
        $group = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $principal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_groups')->insert(['id' => $group, 'account_id' => (string) $account, 'name' => 'Direct ' . $group]);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_id' => $principal, 'principal_group_id' => $group]);
    }
}
