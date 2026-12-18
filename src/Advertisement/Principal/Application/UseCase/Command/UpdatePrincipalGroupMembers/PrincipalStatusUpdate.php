<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalStatus;

readonly class PrincipalStatusUpdate
{
    public function __construct(
        public PrincipalIdentifier $principalIdentifier,
        public PrincipalStatus $status,
    ) {
    }
}
