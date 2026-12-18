<?php

declare(strict_types=1);

namespace Tests\Http\Context;

use Application\Http\Context\AccountContext;
use Application\Http\Context\AdvertisementPrincipalResolver;
use Mockery;
use Source\Account\Account\Domain\ValueObject\AccountStatus;
use Source\Account\Principal\Domain\Entity\Principal as AccountPrincipal;
use Source\Account\Shared\Domain\ValueObject\AccountType;
use Source\Account\Shared\Domain\ValueObject\PrincipalIdentifier as AccountPrincipalIdentifier;
use Source\Advertisement\Principal\Domain\Entity\Principal;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Advertisement\Shared\Domain\Exception\PrincipalNotFoundException;
use Source\Shared\Domain\ValueObject\AccountCategory;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class AdvertisementPrincipalResolverTest extends TestCase
{
    public function testResolveUsesOriginalIdentityAndEffectiveAccountNotProjectedActor(): void
    {
        $identityId = new IdentityIdentifier(StrTestHelper::generateUuid());
        $accountId = new AccountIdentifier(StrTestHelper::generateUuid());
        $advertisementPrincipalId = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $context = new AccountContext(
            new AccountPrincipal(new AccountPrincipalIdentifier(StrTestHelper::generateUuid()), new IdentityIdentifier(StrTestHelper::generateUuid()), $accountId),
            AccountType::CORPORATION,
            AccountStatus::ACTIVE,
            AccountCategory::AGENCY,
            originalIdentityIdentifier: $identityId,
        );
        $principal = new Principal($advertisementPrincipalId, $identityId, $accountId, PrincipalStatus::SUSPENDED);
        /** @var PrincipalRepositoryInterface&Mockery\MockInterface $repository */
        $repository = Mockery::mock(PrincipalRepositoryInterface::class);
        $repository->shouldReceive('findByIdentityIdentifierAndAccountIdentifier')
            ->once()->with($identityId, $accountId)->andReturn($principal);

        $this->assertSame($advertisementPrincipalId, (new AdvertisementPrincipalResolver($repository))->resolve($context));
    }

    public function testResolveThrowsWhenIdentityHasNoPrincipalForEffectiveAccount(): void
    {
        $identityId = new IdentityIdentifier(StrTestHelper::generateUuid());
        $accountId = new AccountIdentifier(StrTestHelper::generateUuid());
        $context = new AccountContext(
            new AccountPrincipal(new AccountPrincipalIdentifier(StrTestHelper::generateUuid()), $identityId, $accountId),
            AccountType::CORPORATION,
            AccountStatus::ACTIVE,
            AccountCategory::AGENCY,
        );
        /** @var PrincipalRepositoryInterface&Mockery\MockInterface $repository */
        $repository = Mockery::mock(PrincipalRepositoryInterface::class);
        $repository->shouldReceive('findByIdentityIdentifierAndAccountIdentifier')->once()->andReturn(null);

        $this->expectException(PrincipalNotFoundException::class);
        (new AdvertisementPrincipalResolver($repository))->resolve($context);
    }
}
