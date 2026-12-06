<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkOutput;

class CreateBankAccountManagementLinkOutputTest extends TestCase
{
    public function testToArrayWithManagementUrl(): void
    {
        $url = 'https://connect.stripe.com/express/login/test';
        $output = new CreateBankAccountManagementLinkOutput();
        $output->setManagementUrl($url);
        self::assertSame(['managementUrl' => $url], $output->toArray());
    }

    public function testToArrayWithoutManagementUrl(): void
    {
        self::assertSame(['managementUrl' => null], (new CreateBankAccountManagementLinkOutput())->toArray());
    }
}
