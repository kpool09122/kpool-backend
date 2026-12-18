<?php

declare(strict_types=1);

namespace Application\Http\Context;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;

readonly class AdvertisementContext
{
    public function __construct(
        public PrincipalIdentifier $principalIdentifier,
    ) {
    }
}
