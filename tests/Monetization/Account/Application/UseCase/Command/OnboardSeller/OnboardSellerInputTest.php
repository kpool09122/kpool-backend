<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\OnboardSeller;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerInput;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\CountryCode;
use Source\Shared\Domain\ValueObject\Email;
use Tests\Helper\StrTestHelper;

class OnboardSellerInputTest extends TestCase
{
    public function testPreservesTypedInputs(): void
    {
        $accountIdentifier = new AccountIdentifier(StrTestHelper::generateUuid());
        $operatorPrincipalIdentifier = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $email = new Email('seller@example.com');
        $countryCode = CountryCode::JAPAN;
        $input = new OnboardSellerInput($accountIdentifier, $operatorPrincipalIdentifier, $email, $countryCode);
        self::assertSame($accountIdentifier, $input->accountIdentifier());
        self::assertSame($operatorPrincipalIdentifier, $input->operatorPrincipalIdentifier());
        self::assertSame($email, $input->email());
        self::assertSame($countryCode, $input->countryCode());
    }
}
