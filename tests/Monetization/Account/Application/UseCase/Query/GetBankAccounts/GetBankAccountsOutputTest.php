<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Query\GetBankAccounts;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\BankAccountReadModel;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsOutput;

class GetBankAccountsOutputTest extends TestCase
{
    public function testRegistrationAndCapabilityAreIndependent(): void
    {
        $output = new GetBankAccountsOutput();
        $output->output(true, []);
        self::assertSame(['canReceivePayout' => true, 'bankAccounts' => []], $output->toArray());

        $bank = new BankAccountReadModel('id', null, '6789', 'usd', false);
        $output->output(false, [$bank]);
        self::assertSame(['canReceivePayout' => false, 'bankAccounts' => [$bank->toArray()]], $output->toArray());
    }
}
