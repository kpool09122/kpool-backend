<?php

declare(strict_types=1);

namespace Tests\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpInput;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Tests\Helper\PrepaidTopUpFixture;
use Tests\Helper\StrTestHelper;

class StartPrepaidTopUpInputTest extends TestCase
{
    public function testPreservesExactValueObjects(): void
    {
        $topUp = PrepaidTopUpFixture::create();
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $input = new StartPrepaidTopUpInput($topUp->accountIdentifier(), $principal, $topUp->paymentMethodIdentifier(), $topUp->money(), $topUp->idempotencyKey());
        self::assertSame($topUp->accountIdentifier(), $input->accountIdentifier());
        self::assertSame($principal, $input->operatorPrincipalIdentifier());
        self::assertSame($topUp->paymentMethodIdentifier(), $input->paymentMethodIdentifier());
        self::assertSame($topUp->money(), $input->money());
        self::assertSame($topUp->idempotencyKey(), $input->idempotencyKey());
    }
}
