<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;

interface GetBankAccountsInterface
{
    /**
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     */
    public function process(GetBankAccountsInputPort $input, GetBankAccountsOutputPort $output): void;
}
