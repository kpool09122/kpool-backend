<?php

declare(strict_types=1);

namespace Source\Monetization\Application\UseCase\Command\ActivateMonetization;

use Source\Monetization\Account\Domain\Factory\MonetizationAccountFactoryInterface;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Monetization\Principal\Application\Exception\SystemRoleNotFoundException;
use Source\Monetization\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Monetization\Principal\Domain\Entity\PrincipalGroup;
use Source\Monetization\Principal\Domain\Entity\Role;
use Source\Monetization\Principal\Domain\Exception\PrincipalAlreadyExistsException;
use Source\Monetization\Principal\Domain\Factory\PrincipalFactoryInterface;
use Source\Monetization\Principal\Domain\Factory\PrincipalGroupFactoryInterface;
use Source\Monetization\Principal\Domain\Repository\PrincipalGroupRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\RoleRepositoryInterface;

readonly class ActivateMonetization implements ActivateMonetizationInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PrincipalFactoryInterface $principalFactory,
        private PrincipalGroupRepositoryInterface $principalGroupRepository,
        private PrincipalGroupFactoryInterface $principalGroupFactory,
        private RoleRepositoryInterface $roleRepository,
        private AccountMembershipServiceInterface $accountMembershipService,
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private MonetizationAccountFactoryInterface $monetizationAccountFactory,
    ) {
    }

    public function process(ActivateMonetizationInputPort $input, ActivateMonetizationOutputPort $output): void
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
        if ($this->accountMembershipService->isAccountOwner($input->identityIdentifier(), $accountIdentifier)) {
            $ownerRole = $this->roleRepository->findSystemByName(Role::OWNER) ?? throw new SystemRoleNotFoundException(Role::OWNER);
            $ownerGroup = $this->principalGroupRepository->findByAccountIdAndName($accountIdentifier, PrincipalGroup::OWNER_GROUP_NAME)
                ?? $this->principalGroupFactory->create(PrincipalGroup::OWNER_GROUP_NAME, [], $accountIdentifier);
            $ownerGroup->addRole($ownerRole);
            $ownerGroup->addMember($principal->principalIdentifier());
            $this->principalGroupRepository->save($ownerGroup);
        }
        if ($this->monetizationAccountRepository->findByAccountIdentifier($accountIdentifier) === null) {
            $this->monetizationAccountRepository->createIfMissing($this->monetizationAccountFactory->create($accountIdentifier));
        }
        $output->setPrincipal($principal);
    }
}
