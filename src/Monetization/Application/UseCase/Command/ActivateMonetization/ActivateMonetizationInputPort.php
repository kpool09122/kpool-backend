<?php

declare(strict_types=1);

namespace Source\Monetization\Application\UseCase\Command\ActivateMonetization;

use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;

interface ActivateMonetizationInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function identityIdentifier(): IdentityIdentifier;
}
