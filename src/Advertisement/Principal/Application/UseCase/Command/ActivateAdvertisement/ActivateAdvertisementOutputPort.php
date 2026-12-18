<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Advertisement\Principal\Domain\Entity\Principal;

interface ActivateAdvertisementOutputPort
{
    public function setPrincipal(Principal $principal): void;

    public function principal(): ?Principal;

    /** @return array{}|array{principalIdentifier: string, identityIdentifier: string} */
    public function toArray(): array;
}
