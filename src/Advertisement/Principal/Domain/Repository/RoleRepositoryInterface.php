<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\Repository;

use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\RoleIdentifier;

interface RoleRepositoryInterface
{
    public function save(Role $role): void;

    public function findSystemByName(string $name): ?Role;

    /** @param RoleIdentifier[] $identifiers
     * @return array<string, Role> */
    public function findByIds(array $identifiers): array;
}
