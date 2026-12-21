<?php

declare(strict_types=1);

namespace Tests\Helper;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;

readonly class AdvertisementImageTestData
{
    public function __construct(public AccountIdentifier $account, public PrincipalIdentifier $principal)
    {
    }

    public static function create(string $role = Role::ADMINISTRATOR, ?AccountIdentifier $account = null): self
    {
        if ($account === null) {
            $account = new AccountIdentifier(StrTestHelper::generateUuid());
            CreateAccount::create((string) $account, ['type' => 'corporation']);
        }
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        CreateIdentity::create($identity, ['email' => (string) $identity . '@example.com']);
        DB::table('advertisement_principals')->insert(['id' => (string) $principal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        $accountPrincipal = StrTestHelper::generateUuid();
        $accountGroup = StrTestHelper::generateUuid();
        DB::table('account_principals')->insert(['id' => $accountPrincipal, 'identity_id' => (string) $identity, 'account_id' => (string) $account, 'status' => 'active']);
        DB::table('account_principal_groups')->insert(['id' => $accountGroup, 'account_id' => (string) $account, 'name' => 'Default', 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('account_principal_group_memberships')->insert(['id' => StrTestHelper::generateUuid(), 'principal_id' => $accountPrincipal, 'principal_group_id' => $accountGroup]);
        app(AdvertisementAuthorizationSeeder::class)->run();
        $group = StrTestHelper::generateUuid();
        DB::table('advertisement_principal_groups')->insert(['id' => $group, 'account_id' => (string) $account, 'name' => 'Test-' . $role . '-' . $principal, 'is_default' => false]);
        DB::table('advertisement_principal_group_role_attachments')->insert(['principal_group_id' => $group, 'role_id' => DB::table('advertisement_roles')->where('name', $role)->whereNull('account_id')->value('id')]);
        DB::table('advertisement_principal_group_memberships')->insert(['principal_group_id' => $group, 'principal_id' => (string) $principal]);

        return new self($account, $principal);
    }

    public static function encodedImage(): string
    {
        $image = imagecreatetruecolor(1280, 320);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();

        return base64_encode($bytes === false ? '' : $bytes);
    }
}
