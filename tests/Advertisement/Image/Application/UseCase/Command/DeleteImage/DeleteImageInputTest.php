<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Command\DeleteImage;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImageInput;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class DeleteImageInputTest extends TestCase
{
    public function testPreservesIdentifiers(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $image = new ImageIdentifier(StrTestHelper::generateUuid());
        $input = new DeleteImageInput($account, $principal, $image);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame($image, $input->imageIdentifier());
    }
}
