<?php

declare(strict_types=1);

namespace Source\Monetization\Application\UseCase\Command\ActivateMonetization;

use Source\Monetization\Principal\Domain\Entity\Principal;

interface ActivateMonetizationOutputPort
{
    public function setPrincipal(Principal $principal): void;

    public function principal(): ?Principal;

    /** @return array<string, mixed> */
    public function toArray(): array;
}
