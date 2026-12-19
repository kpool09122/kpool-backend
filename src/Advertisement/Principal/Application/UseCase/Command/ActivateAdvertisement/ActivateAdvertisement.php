<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Advertisement\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Advertisement\Principal\Application\Exception\SystemRoleNotFoundException;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\Exception\PrincipalAlreadyExistsException;
use Source\Advertisement\Principal\Domain\Factory\PrincipalFactoryInterface;
use Source\Advertisement\Principal\Domain\Factory\PrincipalGroupFactoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalGroupRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\RoleRepositoryInterface;

readonly class ActivateAdvertisement implements ActivateAdvertisementInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PrincipalFactoryInterface $principalFactory,
        private PrincipalGroupRepositoryInterface $principalGroupRepository,
        private PrincipalGroupFactoryInterface $principalGroupFactory,
        private RoleRepositoryInterface $roleRepository,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    public function process(ActivateAdvertisementInputPort $input, ActivateAdvertisementOutputPort $output): void
    {
        $accountIdentifier = $input->accountIdentifier();
        if (! $this->accountMembershipService->belongsToActiveAccount($input->identityIdentifier(), $accountIdentifier)) {
            throw new AccountMembershipRequiredException();
        }
        if ($this->principalRepository->findByIdentityIdentifierAndAccountIdentifier($input->identityIdentifier(), $accountIdentifier) !== null) {
            throw new PrincipalAlreadyExistsException();
        }
        $group = $this->principalGroupRepository->findDefaultByAccountIdentifier($accountIdentifier);
        if ($group === null) {
            $role = $this->roleRepository->findSystemByName(Role::GENERAL) ?? throw new SystemRoleNotFoundException(Role::GENERAL);
            $group = $this->principalGroupFactory->create(PrincipalGroup::GENERAL_GROUP_NAME, [$role->roleIdentifier()], $accountIdentifier, true);
        }
        $principal = $this->principalFactory->create($input->identityIdentifier(), $accountIdentifier);
        $this->principalRepository->save($principal);
        $group->addMember($principal->principalIdentifier());
        $this->principalGroupRepository->save($group);
        $administratorRole = $this->roleRepository->findSystemByName(Role::ADMINISTRATOR) ?? throw new SystemRoleNotFoundException(Role::ADMINISTRATOR);
        $administratorGroup = $this->principalGroupRepository->findByAccountIdAndName($accountIdentifier, PrincipalGroup::ADMINISTRATOR_GROUP_NAME)
            ?? $this->principalGroupFactory->create(PrincipalGroup::ADMINISTRATOR_GROUP_NAME, [], $accountIdentifier);
        $administratorGroup->addRole($administratorRole);
        if ($this->accountMembershipService->isAccountOwner($input->identityIdentifier(), $accountIdentifier)) {
            $ownerRole = $this->roleRepository->findSystemByName(Role::OWNER) ?? throw new SystemRoleNotFoundException(Role::OWNER);
            $ownerGroup = $this->principalGroupRepository->findByAccountIdAndName($accountIdentifier, PrincipalGroup::OWNER_GROUP_NAME)
                ?? $this->principalGroupFactory->create(PrincipalGroup::OWNER_GROUP_NAME, [], $accountIdentifier);
            $ownerGroup->addRole($ownerRole);
            $ownerGroup->addMember($principal->principalIdentifier());
            $administratorGroup->addMember($principal->principalIdentifier());
            $this->principalGroupRepository->save($ownerGroup);
        }
        $this->principalGroupRepository->save($administratorGroup);
        $output->setPrincipal($principal);
    }
}
