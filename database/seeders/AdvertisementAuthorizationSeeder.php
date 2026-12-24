<?php

declare(strict_types=1);

namespace Database\Seeders;

use Application\Models\Advertisement\Principal as PrincipalModel;
use Illuminate\Database\Seeder;
use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\Factory\PrincipalGroupFactoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalGroupRepositoryInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Advertisement\Principal\Domain\Entity\Policy;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\Repository\PolicyRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\RoleRepositoryInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Effect;
use Source\Advertisement\Principal\Domain\ValueObject\PolicyIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Principal\Domain\ValueObject\RoleIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\Statement;

class AdvertisementAuthorizationSeeder extends Seeder
{
    public function __construct(
        private readonly PolicyRepositoryInterface $policyRepository,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly PrincipalGroupRepositoryInterface $principalGroupRepository,
        private readonly PrincipalGroupFactoryInterface $principalGroupFactory,
    ) {
    }

    public function run(): void
    {
        $imageRead = new PolicyIdentifier('09940000-0000-7000-8000-000000000001');
        $imageUpload = new PolicyIdentifier('09940000-0000-7000-8000-000000000002');
        $this->policyRepository->save(new Policy($imageRead, 'IMAGE_READ', [new Statement(Effect::ALLOW, [Action::IMAGE_READ], [ResourceType::IMAGE])], null));
        $this->policyRepository->save(new Policy($imageUpload, 'IMAGE_UPLOAD', [new Statement(Effect::ALLOW, [Action::IMAGE_UPLOAD], [ResourceType::IMAGE])], null));
        $imageDelete = new PolicyIdentifier('09990000-0000-7000-8000-000000000001');
        $this->policyRepository->save(new Policy($imageDelete, 'IMAGE_DELETE', [new Statement(Effect::ALLOW, [Action::IMAGE_DELETE], [ResourceType::IMAGE])], null));
        $advertisementCreate = new PolicyIdentifier('10030000-0000-7000-8000-000000000001');
        $this->policyRepository->save(new Policy($advertisementCreate, 'ADVERTISEMENT_CREATE', [new Statement(Effect::ALLOW, [Action::ADVERTISEMENT_CREATE], [ResourceType::ADVERTISEMENT])], null));
        $advertisementRead = new PolicyIdentifier('10010000-0000-7000-8000-000000000001');
        $this->policyRepository->save(new Policy($advertisementRead, 'ADVERTISEMENT_READ', [new Statement(Effect::ALLOW, [Action::ADVERTISEMENT_READ], [ResourceType::ADVERTISEMENT])], null));
        $advertisementUpdate = new PolicyIdentifier('10080000-0000-7000-8000-000000000001');
        $this->policyRepository->save(new Policy($advertisementUpdate, 'ADVERTISEMENT_UPDATE', [new Statement(Effect::ALLOW, [Action::ADVERTISEMENT_UPDATE], [ResourceType::ADVERTISEMENT])], null));
        $advertisementDelete = new PolicyIdentifier('10090000-0000-7000-8000-000000000001');
        $this->policyRepository->save(new Policy($advertisementDelete, 'ADVERTISEMENT_DELETE', [new Statement(Effect::ALLOW, [Action::ADVERTISEMENT_DELETE], [ResourceType::ADVERTISEMENT])], null));
        $administrator = new Role(new RoleIdentifier('09940000-0000-7000-8000-000000000003'), Role::ADMINISTRATOR, [$imageRead, $imageUpload, $imageDelete, $advertisementCreate, $advertisementRead, $advertisementUpdate, $advertisementDelete], null);
        $this->roleRepository->save($administrator);
        foreach (PrincipalModel::query()->select('account_id')->distinct()->cursor() as $principal) {
            $account = new AccountIdentifier($principal->account_id);
            $group = $this->principalGroupRepository->findByAccountIdAndName($account, PrincipalGroup::ADMINISTRATOR_GROUP_NAME)
                ?? $this->principalGroupFactory->create(PrincipalGroup::ADMINISTRATOR_GROUP_NAME, [], $account);
            if (! $group->hasRole($administrator->roleIdentifier())) {
                $group->addRole($administrator);
                $this->principalGroupRepository->save($group);
            }
        }
        $read = new PolicyIdentifier('09820000-0000-7000-8000-000000000001');
        $manage = new PolicyIdentifier('09820000-0000-7000-8000-000000000002');
        $this->policyRepository->save(new Policy($read, 'PRINCIPAL_GROUP_READ', [
            new Statement(Effect::ALLOW, [Action::PRINCIPAL_GROUP_READ], [ResourceType::PRINCIPAL_GROUP]),
        ], null));
        $this->policyRepository->save(new Policy($manage, 'PRINCIPAL_GROUP_MANAGE', [
            new Statement(Effect::ALLOW, [Action::PRINCIPAL_GROUP_MANAGE], [ResourceType::PRINCIPAL_GROUP]),
        ], null));
        $this->roleRepository->save(new Role(new RoleIdentifier('09820000-0000-7000-8000-000000000003'), Role::OWNER, [$read, $manage], null));
        $this->roleRepository->save(new Role(new RoleIdentifier('09820000-0000-7000-8000-000000000004'), Role::GENERAL, [$read], null));
    }
}
