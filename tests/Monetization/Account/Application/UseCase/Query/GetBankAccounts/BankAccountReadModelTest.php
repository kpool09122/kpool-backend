<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\BankAccountReadModel;

class BankAccountReadModelTest extends TestCase
{
    public function testSerializesOnlyAllowlistedMaskedFields(): void
    {
        self::assertSame(['payoutAccountIdentifier' => 'id', 'bankName' => null, 'last4' => null, 'currency' => 'eur', 'isDefault' => true], (new BankAccountReadModel('id', null, null, 'eur', true))->toArray());
    }
}
