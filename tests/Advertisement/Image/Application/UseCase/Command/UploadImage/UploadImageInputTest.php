<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Command\UploadImage;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInput;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class UploadImageInputTest extends TestCase
{
    public function testPreservesInputValues(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $input = new UploadImageInput($account, $principal, 'encoded');
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame('encoded', $input->base64EncodedImage());
    }
}
