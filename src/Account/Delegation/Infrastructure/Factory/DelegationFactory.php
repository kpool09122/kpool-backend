<?php

declare(strict_types=1);

namespace Source\Account\Delegation\Infrastructure\Factory;

use DateTimeImmutable;
use Ramsey\Uuid\Uuid;
use Source\Account\Affiliation\Domain\Entity\Affiliation;
use Source\Account\Delegation\Domain\Entity\Delegation;
use Source\Account\Delegation\Domain\Exception\DelegationRequesterNotAffiliatedException;
use Source\Account\Delegation\Domain\Factory\DelegationFactoryInterface;
use Source\Account\Delegation\Domain\ValueObject\DelegationDirection;
use Source\Account\Delegation\Domain\ValueObject\DelegationStatus;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\DelegationIdentifier;

readonly class DelegationFactory implements DelegationFactoryInterface
{
    public function create(Affiliation $affiliation, AccountIdentifier $requestedByAccountIdentifier): Delegation
    {
        $requestedBy = (string) $requestedByAccountIdentifier;
        $agency = (string) $affiliation->agencyAccountIdentifier();
        $talent = (string) $affiliation->talentAccountIdentifier();

        if ($requestedBy !== $agency && $requestedBy !== $talent) {
            throw new DelegationRequesterNotAffiliatedException();
        }

        return new Delegation(
            new DelegationIdentifier(Uuid::uuid7()->toString()),
            $affiliation->affiliationIdentifier(),
            $affiliation->agencyAccountIdentifier(),
            $affiliation->talentAccountIdentifier(),
            $requestedByAccountIdentifier,
            DelegationStatus::PENDING,
            $requestedBy === $agency ? DelegationDirection::FROM_AGENCY : DelegationDirection::FROM_TALENT,
            new DateTimeImmutable(),
            null,
            null,
        );
    }
}
