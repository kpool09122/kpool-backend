<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkInput;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class CreateBankAccountManagementLinkInputTest extends TestCase
{
    public function testPreservesTypedInputs(): void
    {
        $accountIdentifier = new AccountIdentifier(StrTestHelper::generateUuid());
        $operatorPrincipalIdentifier = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $input = new CreateBankAccountManagementLinkInput($accountIdentifier, $operatorPrincipalIdentifier);
        self::assertSame($accountIdentifier, $input->accountIdentifier());
        self::assertSame($operatorPrincipalIdentifier, $input->operatorPrincipalIdentifier());
    }
}
