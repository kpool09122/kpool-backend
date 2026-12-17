<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\Factory;

use Source\Advertisement\Principal\Domain\Entity\Principal;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;

interface PrincipalFactoryInterface
{
    public function create(IdentityIdentifier $identityIdentifier, AccountIdentifier $accountIdentifier): Principal;
}
