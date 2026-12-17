<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal;

use Source\Advertisement\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Advertisement\Principal\Application\UseCase\Query\PrincipalReadModel;
use Source\Advertisement\Shared\Domain\Exception\PrincipalNotFoundException;

interface GetCurrentPrincipalInterface
{
    /** @throws AccountMembershipRequiredException
     * @throws PrincipalNotFoundException */
    public function process(GetCurrentPrincipalInputPort $input): PrincipalReadModel;
}
