<?php

declare(strict_types=1);

namespace Source\Monetization\Application\UseCase\Command\ActivateMonetization;

use Source\Monetization\Principal\Application\Exception\AccountMembershipRequiredException;
use Source\Monetization\Principal\Application\Exception\SystemRoleNotFoundException;
use Source\Monetization\Principal\Domain\Exception\PrincipalAlreadyExistsException;

interface ActivateMonetizationInterface
{
    /**
     * @param ActivateMonetizationInputPort $inputPort
     */
    /** @throws PrincipalAlreadyExistsException
     * @throws AccountMembershipRequiredException
     * @throws SystemRoleNotFoundException */
    public function process(ActivateMonetizationInputPort $inputPort, ActivateMonetizationOutputPort $output): void;
}
