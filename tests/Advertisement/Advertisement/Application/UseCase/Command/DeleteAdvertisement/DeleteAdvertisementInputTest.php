<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisementInput;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class DeleteAdvertisementInputTest extends TestCase
{
    public function testPreservesIdentifiers(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $advertisement = new AdvertisementIdentifier(StrTestHelper::generateUuid());
        $input = new DeleteAdvertisementInput($account, $principal, $advertisement);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame($advertisement, $input->advertisementIdentifier());
    }
}
