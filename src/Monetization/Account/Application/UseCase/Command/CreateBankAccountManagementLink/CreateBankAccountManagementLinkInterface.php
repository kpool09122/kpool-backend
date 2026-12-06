<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Domain\Exception\ConnectedAccountNotLinkedException;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;

interface CreateBankAccountManagementLinkInterface
{
    /**
     * @param CreateBankAccountManagementLinkInputPort $input
     * @param CreateBankAccountManagementLinkOutputPort $output
     * @return void
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     * @throws ConnectedAccountNotLinkedException
     * @throws StripeConnectException
     */
    public function process(CreateBankAccountManagementLinkInputPort $input, CreateBankAccountManagementLinkOutputPort $output): void;
}
