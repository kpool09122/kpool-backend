<?php

declare(strict_types=1);

namespace Tests\Monetization\Application\UseCase\Command\ActivateMonetization;

use Source\Monetization\Application\UseCase\Command\ActivateMonetization\ActivateMonetizationInput;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class ActivateMonetizationInputTest extends TestCase
{
    public function testPublicApi(): void
    {
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $account = new AccountIdentifier('00000000-0000-7000-8000-000000000009');
        $input = new ActivateMonetizationInput($identity, $account);
        $this->assertSame($account, $input->accountIdentifier());
        $this->assertSame($identity, $input->identityIdentifier());
    }
}
