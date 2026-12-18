<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement;

use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInput;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class ActivateAdvertisementInputTest extends TestCase
{
    public function testPublicApi(): void
    {
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $account = new AccountIdentifier('00000000-0000-7000-8000-000000000009');
        $input = new ActivateAdvertisementInput($identity, $account);
        $this->assertSame($account, $input->accountIdentifier());
        $this->assertSame($identity, $input->identityIdentifier());
    }
}
