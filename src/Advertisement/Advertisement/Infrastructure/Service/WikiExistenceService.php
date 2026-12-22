<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Infrastructure\Service;

use Application\Models\Wiki\Wiki;
use Source\Advertisement\Advertisement\Application\Service\WikiExistenceServiceInterface;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class WikiExistenceService implements WikiExistenceServiceInterface
{
    public function exists(WikiIdentifier $wikiIdentifier): bool
    {
        return Wiki::query()->where('id', (string) $wikiIdentifier)->exists();
    }
}
