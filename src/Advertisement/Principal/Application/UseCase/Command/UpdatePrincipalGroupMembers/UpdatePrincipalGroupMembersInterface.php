<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers;

use InvalidArgumentException;
use Source\Advertisement\Principal\Application\Exception\CannotRemoveLastAdvertisementAdministratorException;
use Source\Advertisement\Principal\Application\Exception\PrincipalGroupNotFoundException;
use Source\Advertisement\Principal\Application\Exception\PrincipalNotFoundException;
use Source\Advertisement\Principal\Domain\Exception\PrincipalStatusChangeForbiddenException;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

interface UpdatePrincipalGroupMembersInterface
{
    /**
     * @throws UnauthorizedException
     * @throws InvalidArgumentException
     * @throws PrincipalGroupNotFoundException
     * @throws PrincipalNotFoundException
     * @throws PrincipalStatusChangeForbiddenException
     * @throws CannotRemoveLastAdvertisementAdministratorException
     */
    public function process(UpdatePrincipalGroupMembersInputPort $input, UpdatePrincipalGroupMembersOutputPort $output): void;
}
