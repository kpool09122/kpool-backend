<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\Repository;

use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalGroupIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface PrincipalGroupRepositoryInterface
{
    /** @return PrincipalGroup[] */
    public function findByAccountId(AccountIdentifier $accountIdentifier): array;

    public function findById(PrincipalGroupIdentifier $principalGroupIdentifier): ?PrincipalGroup;

    public function findDefaultByAccountIdentifier(AccountIdentifier $accountIdentifier): ?PrincipalGroup;

    public function findByAccountIdAndName(AccountIdentifier $accountIdentifier, string $name): ?PrincipalGroup;

    public function delete(PrincipalGroup $principalGroup): void;

    public function save(PrincipalGroup $principalGroup): void;

    /** @return PrincipalGroup[] */
    public function findByPrincipalId(PrincipalIdentifier $principalIdentifier): array;
}
