<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Repository;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;
use ValueError;

#[Group('useDb')]
class PrincipalStatusPersistenceTest extends TestCase
{
    public function testMigrationDefaultsAndStatusRoundTrip(): void
    {
        $accountId = StrTestHelper::generateUuid();
        $identityId = StrTestHelper::generateUuid();
        $principalId = new PrincipalIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create($accountId);
        CreateIdentity::create(new IdentityIdentifier($identityId));
        DB::table('advertisement_principals')->insert([
            'id' => (string) $principalId,
            'identity_id' => $identityId,
            'account_id' => $accountId,
        ]);
        self::assertSame('active', DB::table('advertisement_principals')->where('id', (string) $principalId)->value('status'));
        /** @var PrincipalRepositoryInterface $repository */
        $repository = $this->app()->make(PrincipalRepositoryInterface::class);
        $principal = $repository->findById($principalId);
        self::assertNotNull($principal);
        self::assertSame(PrincipalStatus::ACTIVE, $principal->status());
        $principal->changeStatus(PrincipalStatus::SUSPENDED);
        $repository->save($principal);
        self::assertSame(PrincipalStatus::SUSPENDED, $repository->findById($principalId)?->status());
        self::assertSame(PrincipalStatus::SUSPENDED, $repository->findByIds([$principalId])[(string) $principalId]->status());
        self::assertSame(PrincipalStatus::SUSPENDED, $repository->findByIdentityIdentifierAndAccountIdentifier($principal->identityIdentifier(), $principal->accountIdentifier())?->status());
        $principal->changeStatus(PrincipalStatus::ACTIVE);
        $repository->save($principal);
        self::assertSame(PrincipalStatus::ACTIVE, $repository->findById($principalId)?->status());
        DB::table('advertisement_principals')->where('id', (string) $principalId)->update(['status' => 'forced_stop']);
        self::assertSame(PrincipalStatus::FORCED_STOP, $repository->findById($principalId)->status());
        self::assertSame(PrincipalStatus::FORCED_STOP, $repository->findAllByIdentityIdentifier($principal->identityIdentifier())[0]->status());
        $forcedStop = $repository->findById($principalId);
        $repository->save($forcedStop);
        self::assertSame('forced_stop', DB::table('advertisement_principals')->where('id', (string) $principalId)->value('status'));

        DB::table('advertisement_principals')->where('id', (string) $principalId)->update(['status' => 'unknown']);
        $this->expectException(ValueError::class);
        $repository->findById($principalId);
    }
}
