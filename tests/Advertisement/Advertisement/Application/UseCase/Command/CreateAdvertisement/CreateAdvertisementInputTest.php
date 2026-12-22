<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisementInput;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class CreateAdvertisementInputTest extends TestCase
{
    public function testPreservesExactValueObjects(): void
    {
        $account = new AccountIdentifier(Fixture::id());
        $principal = new PrincipalIdentifier(Fixture::id(2));
        $wiki = new WikiIdentifier(Fixture::id(3));
        $creative = Fixture::creative();
        $terms = Fixture::terms();
        $input = new CreateAdvertisementInput($account, $principal, $wiki, $creative, $terms);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame($wiki, $input->wikiIdentifier());
        self::assertSame($creative, $input->creative());
        self::assertSame($terms, $input->terms());
    }
}
