<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Query\ListImages;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class ListImagesInputTest extends TestCase
{
    public function testPreservesInputValues(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $input = new ListImagesInput($account, $principal, 2, 5);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame(2, $input->page());
        self::assertSame(5, $input->perPage());
    }
}
