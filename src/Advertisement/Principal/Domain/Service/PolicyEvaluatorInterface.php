<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\Service;

use Source\Advertisement\Principal\Domain\Entity\Principal;
use Source\Advertisement\Principal\Domain\Entity\PrincipalGroup;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;

interface PolicyEvaluatorInterface
{
    /** @param array<PrincipalGroup>|null $principalGroups */
    public function evaluate(Principal $principal, Action $action, Resource $resource, ?array $principalGroups = null): bool;
}
