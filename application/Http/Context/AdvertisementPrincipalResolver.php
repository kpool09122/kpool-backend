<?php

declare(strict_types=1);

namespace Application\Http\Context;

use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\PrincipalNotFoundException;

readonly class AdvertisementPrincipalResolver
{
    public function __construct(private PrincipalRepositoryInterface $principalRepository)
    {
    }

    public function resolve(AccountContext $accountContext): PrincipalIdentifier
    {
        $principal = $this->principalRepository->findByIdentityIdentifierAndAccountIdentifier(
            $accountContext->originalIdentityIdentifier(),
            $accountContext->principal()->accountIdentifier(),
        );
        if ($principal === null) {
            throw new PrincipalNotFoundException();
        }

        return $principal->principalIdentifier();
    }
}
