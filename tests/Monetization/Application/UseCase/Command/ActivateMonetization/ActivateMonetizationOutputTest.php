<?php

declare(strict_types=1);

namespace Tests\Monetization\Application\UseCase\Command\ActivateMonetization;

use Source\Monetization\Application\UseCase\Command\ActivateMonetization\ActivateMonetizationOutput;
use Source\Monetization\Principal\Domain\Entity\Principal;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class ActivateMonetizationOutputTest extends TestCase
{
    public function testPublicApi(): void
    {
        $output = new ActivateMonetizationOutput();
        $this->assertSame([], $output->toArray());
        $this->assertNull($output->principal());
        $principal = new Principal(new PrincipalIdentifier(StrTestHelper::generateUuid()), new IdentityIdentifier(StrTestHelper::generateUuid()), new AccountIdentifier('00000000-0000-7000-8000-000000000009'), PrincipalStatus::ACTIVE);
        $output->setPrincipal($principal);
        $this->assertSame($principal, $output->principal());
        $this->assertSame(['principalIdentifier' => (string) $principal->principalIdentifier(), 'identityIdentifier' => (string) $principal->identityIdentifier()], $output->toArray());
    }
}
