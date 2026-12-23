<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementInput;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class UpdateAdvertisementInputTest extends TestCase
{
    public function testPreservesExactValueObjects(): void
    {
        $account = new AccountIdentifier(Fixture::id());
        $principal = new PrincipalIdentifier(Fixture::id(2));
        $id = new AdvertisementIdentifier(Fixture::id(3));
        $creative = Fixture::creative();
        $terms = Fixture::terms();
        $input = new UpdateAdvertisementInput($account, $principal, $id, $creative, $terms);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame($id, $input->advertisementIdentifier());
        self::assertSame($creative, $input->creative());
        self::assertSame($terms, $input->terms());
    }
}
