<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\Service;

use Source\Shared\Domain\ValueObject\WikiIdentifier;

interface WikiExistenceServiceInterface
{
    public function exists(WikiIdentifier $wikiIdentifier): bool;
}
