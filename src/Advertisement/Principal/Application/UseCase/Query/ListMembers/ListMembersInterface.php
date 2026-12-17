<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Query\ListMembers;

use Source\Advertisement\Principal\Application\UseCase\Query\PrincipalGroupMemberReadModel;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface ListMembersInterface
{
    /**
     * @return array<int, PrincipalGroupMemberReadModel>
     * @throws UnauthorizedException
     */
    public function process(ListMembersInputPort $input): array;
}
