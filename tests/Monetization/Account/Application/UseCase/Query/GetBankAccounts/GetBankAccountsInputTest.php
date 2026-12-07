<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsInput;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class GetBankAccountsInputTest extends TestCase
{
    public function testPreservesContextIdentifiers(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $input = new GetBankAccountsInput($account, $principal);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->operatorPrincipalIdentifier());
    }
}
