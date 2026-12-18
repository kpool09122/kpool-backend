<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;

interface ActivateAdvertisementInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function identityIdentifier(): IdentityIdentifier;
}
