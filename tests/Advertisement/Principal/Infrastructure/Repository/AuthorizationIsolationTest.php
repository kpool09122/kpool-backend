<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Repository;

use Database\Seeders\MasterDataSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Domain\Entity\Policy;
use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\Repository\PolicyRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalGroupRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\RoleRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Effect;
use Source\Advertisement\Principal\Domain\ValueObject\PolicyIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalGroupIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Principal\Domain\ValueObject\Statement;
use Source\Monetization\Principal\Domain\Entity\Principal as MonetizationPrincipal;
use Source\Monetization\Principal\Domain\Entity\PrincipalGroup as MonetizationPrincipalGroup;
use Source\Monetization\Principal\Domain\Repository\PrincipalGroupRepositoryInterface as MonetizationPrincipalGroupRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface as MonetizationPrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\RoleRepositoryInterface as MonetizationRoleRepositoryInterface;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalGroupIdentifier as MonetizationPrincipalGroupIdentifier;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier as MonetizationPrincipalIdentifier;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus as MonetizationPrincipalStatus;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\AdvertisementPrincipalTestData;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateIdentity;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class AuthorizationIsolationTest extends TestCase
{
    /** @return iterable<string, array{string, Effect}> */
    public static function foreignAssociations(): iterable
    {
        foreach (['group', 'role', 'policy'] as $association) {
            yield "$association allow" => [$association, Effect::ALLOW];
            yield "$association deny" => [$association, Effect::DENY];
        }
    }

    #[DataProvider('foreignAssociations')]
    public function testForeignAssociationCannotGrantOrDenyAccess(string $association, Effect $effect): void
    {
        $data = AdvertisementPrincipalTestData::create();
        $account = $data->principal->accountIdentifier();
        $foreignAccount = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account);
        CreateAccount::create((string) $foreignAccount);
        CreateIdentity::create($data->principal->identityIdentifier());
        $this->app()->make(PrincipalRepositoryInterface::class)->save($data->principal);
        $policyRepository = $this->app()->make(PolicyRepositoryInterface::class);
        $roleRepository = $this->app()->make(RoleRepositoryInterface::class);
        $principalGroupRepository = $this->app()->make(PrincipalGroupRepositoryInterface::class);
        $policyId = new PolicyIdentifier(StrTestHelper::generateUuid());
        $policyRepository->save(new Policy($policyId, 'foreign', [new Statement($effect, [Action::PRINCIPAL_GROUP_READ], [ResourceType::PRINCIPAL_GROUP])], $association === 'policy' ? $foreignAccount : $account));
        $roleRepository->save(new Role($data->role->roleIdentifier(), 'foreign', [$policyId], $association === 'role' ? $foreignAccount : $account));
        $principalGroupRepository->save(new PrincipalGroup($data->group->principalGroupIdentifier(), 'foreign', [$data->role->roleIdentifier()], $association === 'group' ? $foreignAccount : $account, false, null, [$data->principal->principalIdentifier()]));
        $policyEvaluator = $this->app()->make(PolicyEvaluatorInterface::class);
        $resource = new Resource(ResourceType::PRINCIPAL_GROUP, $account);
        self::assertFalse($policyEvaluator->evaluate($data->principal, Action::PRINCIPAL_GROUP_READ, $resource));

        $this->seed(MasterDataSeeder::class);
        $general = $roleRepository->findSystemByName(Role::GENERAL);
        self::assertNotNull($general);
        $localGroup = new PrincipalGroup(
            new PrincipalGroupIdentifier(StrTestHelper::generateUuid()),
            'local',
            [$general->roleIdentifier()],
            $account,
            false,
            null,
            [$data->principal->principalIdentifier()],
        );
        $principalGroupRepository->save($localGroup);
        self::assertTrue($policyEvaluator->evaluate($data->principal, Action::PRINCIPAL_GROUP_READ, $resource));
        self::assertFalse($policyEvaluator->evaluate($data->principal, Action::PRINCIPAL_GROUP_READ, new Resource(ResourceType::PRINCIPAL_GROUP, $foreignAccount)));
    }

    public function testExistingContextMembershipWithSameIdentifiersDoesNotGrantAdvertisementAccess(): void
    {
        $data = AdvertisementPrincipalTestData::create();
        CreateAccount::create((string) $data->principal->accountIdentifier());
        CreateIdentity::create($data->principal->identityIdentifier());
        $this->seed(MasterDataSeeder::class);
        $this->app()->make(PrincipalRepositoryInterface::class)->save($data->principal);
        $owner = $this->app()->make(MonetizationRoleRepositoryInterface::class)->findSystemByName(Role::OWNER);
        self::assertNotNull($owner);
        $this->app()->make(MonetizationPrincipalRepositoryInterface::class)->save(new MonetizationPrincipal(
            new MonetizationPrincipalIdentifier((string) $data->principal->principalIdentifier()),
            $data->principal->identityIdentifier(),
            $data->principal->accountIdentifier(),
            MonetizationPrincipalStatus::ACTIVE,
        ));
        $this->app()->make(MonetizationPrincipalGroupRepositoryInterface::class)->save(new MonetizationPrincipalGroup(
            new MonetizationPrincipalGroupIdentifier((string) $data->group->principalGroupIdentifier()),
            'owners',
            [$owner->roleIdentifier()],
            $data->principal->accountIdentifier(),
            false,
            null,
            [new MonetizationPrincipalIdentifier((string) $data->principal->principalIdentifier())],
        ));
        self::assertSame([], $this->app()->make(PrincipalGroupRepositoryInterface::class)->findByPrincipalId($data->principal->principalIdentifier()));
        self::assertFalse($this->app()->make(PolicyEvaluatorInterface::class)->evaluate($data->principal, Action::PRINCIPAL_GROUP_READ, new Resource(ResourceType::PRINCIPAL_GROUP, $data->principal->accountIdentifier())));
    }
}
