<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface ListAdvertisementsInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function principalIdentifier(): PrincipalIdentifier;

    public function cursor(): ?string;

    public function perPage(): int;
}
