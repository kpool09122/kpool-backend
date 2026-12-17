<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Service;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Infrastructure\Service\AccountMembershipService;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class AccountMembershipServiceTest extends TestCase
{
    public function testRequiresActivePrincipalAndActualSameAccountGroupMembership(): void
    {
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($identity);
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        $service = new AccountMembershipService();
        self::assertFalse($service->belongsToActiveAccount($identity, $account));
        self::assertFalse($service->belongsToAccount($identity, $account));
        $id = StrTestHelper::generateUuid();
        $groupId = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $id, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        self::assertFalse($service->belongsToActiveAccount($identity, $account));
        self::assertFalse($service->belongsToAccount($identity, $account));
        DB::table('account_principal_groups')->insert(['id' => $groupId, 'account_id' => (string) $account, 'name' => 'General']);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_group_id' => $groupId, 'principal_id' => $id]);
        self::assertTrue($service->belongsToActiveAccount($identity, $account));
        self::assertTrue($service->belongsToAccount($identity, $account));
        foreach (['individual', null] as $type) {
            DB::table('accounts')->update(['type' => $type]);
            self::assertFalse($service->belongsToActiveAccount($identity, $account));
            self::assertFalse($service->belongsToAccount($identity, $account));
        }
        DB::table('accounts')->update(['type' => 'corporation']);
        foreach (['suspended', 'forced_stop'] as $status) {
            DB::table('account_principals')->where('id', $id)->update(['status' => $status]);
            self::assertFalse($service->belongsToActiveAccount($identity, $account));
            self::assertTrue($service->belongsToAccount($identity, $account));
        }
        DB::table('account_principals')->update(['status' => 'active']);
        foreach (['suspended', 'forced_stop'] as $status) {
            DB::table('accounts')->update(['status' => $status]);
            self::assertFalse($service->belongsToActiveAccount($identity, $account));
            self::assertTrue($service->belongsToAccount($identity, $account));
        }
        $foreign = StrTestHelper::generateUuid();
        CreateAccount::create($foreign, ['type' => 'corporation']);
        DB::table('account_principal_groups')->update(['account_id' => $foreign]);
        self::assertFalse($service->belongsToActiveAccount($identity, $account));
        self::assertFalse($service->belongsToAccount($identity, $account));
        self::assertFalse($service->isAccountOwner($identity, $account));
    }
}
