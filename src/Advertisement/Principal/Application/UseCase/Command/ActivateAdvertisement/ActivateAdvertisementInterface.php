<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Advertisement\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Advertisement\Principal\Application\Exception\SystemRoleNotFoundException;
use Source\Advertisement\Principal\Domain\Exception\PrincipalAlreadyExistsException;

interface ActivateAdvertisementInterface
{
    /** @throws PrincipalAlreadyExistsException
     * @throws AccountMembershipRequiredException
     * @throws SystemRoleNotFoundException */
    public function process(ActivateAdvertisementInputPort $inputPort, ActivateAdvertisementOutputPort $output): void;
}
