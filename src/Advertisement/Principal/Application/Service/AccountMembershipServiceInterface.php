<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\Service;

use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;

interface AccountMembershipServiceInterface
{
    public function belongsToAccount(IdentityIdentifier $identityIdentifier, AccountIdentifier $accountIdentifier): bool;

    public function isAccountOwner(IdentityIdentifier $identityIdentifier, AccountIdentifier $accountIdentifier): bool;

    public function belongsToActiveAccount(IdentityIdentifier $identityIdentifier, AccountIdentifier $accountIdentifier): bool;
}
