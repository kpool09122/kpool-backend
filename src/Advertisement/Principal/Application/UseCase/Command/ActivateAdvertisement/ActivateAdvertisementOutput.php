<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Advertisement\Principal\Domain\Entity\Principal;

class ActivateAdvertisementOutput implements ActivateAdvertisementOutputPort
{
    private ?Principal $principal = null;

    public function setPrincipal(Principal $principal): void
    {
        $this->principal = $principal;
    }

    public function principal(): ?Principal
    {
        return $this->principal;
    }

    /** @return array{}|array{principalIdentifier: string, identityIdentifier: string} */
    public function toArray(): array
    {
        if ($this->principal === null) {
            return [];
        }
        $principal = $this->principal;

        return [
            'principalIdentifier' => (string) $principal->principalIdentifier(),
            'identityIdentifier' => (string) $principal->identityIdentifier(),
        ];
    }
}
