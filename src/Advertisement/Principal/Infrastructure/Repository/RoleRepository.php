<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Infrastructure\Repository;

use Application\Models\Advertisement\Role as RoleEloquent;
use Application\Models\Advertisement\RolePolicyAttachment as AttachmentEloquent;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\Repository\RoleRepositoryInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PolicyIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\RoleIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

class RoleRepository implements RoleRepositoryInterface
{
    public function save(Role $role): void
    {
        $policyIds = array_values(array_unique(array_map(static fn (PolicyIdentifier $id): string => (string) $id, $role->policies())));
        $roleId = (string) $role->roleIdentifier();
        RoleEloquent::query()->updateOrCreate(
            ['id' => $roleId],
            [
                'account_id' => $role->accountIdentifier() === null ? null : (string) $role->accountIdentifier(),
                'name' => $role->name(),
            ],
        );
        AttachmentEloquent::query()->where('role_id', $roleId)->delete();
        $records = array_map(
            static fn (string $policyId): array => ['role_id' => $roleId, 'policy_id' => $policyId],
            $policyIds,
        );
        if ($records !== []) {
            AttachmentEloquent::query()->insert($records);
        }
    }

    public function findSystemByName(string $name): ?Role
    {
        $model = RoleEloquent::query()
            ->with('policyAttachments')
            ->whereNull('account_id')
            ->where('name', $name)
            ->first();

        return $model === null ? null : $this->toDomainEntity($model);
    }

    /** @param RoleIdentifier[] $identifiers
     * @return array<string, Role> */
    public function findByIds(array $identifiers): array
    {
        if ($identifiers === []) {
            return [];
        }

        $models = RoleEloquent::query()
            ->with('policyAttachments')
            ->whereIn('id', array_map(static fn (RoleIdentifier $id): string => (string) $id, $identifiers))
            ->get();
        $result = [];
        foreach ($models as $model) {
            $result[$model->id] = $this->toDomainEntity($model);
        }

        return $result;
    }

    private function toDomainEntity(RoleEloquent $model): Role
    {
        return new Role(
            new RoleIdentifier($model->id),
            $model->name,
            $model->policyAttachments
                ->map(static fn (AttachmentEloquent $attachment): PolicyIdentifier => new PolicyIdentifier($attachment->policy_id))
                ->all(),
            $model->account_id === null ? null : new AccountIdentifier($model->account_id),
        );
    }
}
