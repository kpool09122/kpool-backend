<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInput;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class ListAdvertisementsInputTest extends TestCase
{
    public function testStartsWithoutCursorAndDefaultsToTwentyAdvertisements(): void
    {
        $input = new ListAdvertisementsInput(
            new AccountIdentifier(StrTestHelper::generateUuid()),
            new PrincipalIdentifier(StrTestHelper::generateUuid()),
        );

        self::assertNull($input->cursor());
        self::assertSame(10, $input->perPage());
    }

    public function testPreservesInputValues(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $input = new ListAdvertisementsInput($account, $principal, 'next-cursor', 5);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame('next-cursor', $input->cursor());
        self::assertSame(5, $input->perPage());
    }
}
