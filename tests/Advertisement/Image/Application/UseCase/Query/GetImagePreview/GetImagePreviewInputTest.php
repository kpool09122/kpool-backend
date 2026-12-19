<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Query\GetImagePreview;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInput;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;

class GetImagePreviewInputTest extends TestCase
{
    public function testPreservesInputValues(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $image = new ImageIdentifier(StrTestHelper::generateUuid());
        $input = new GetImagePreviewInput($account, $principal, $image);
        self::assertSame($account, $input->accountIdentifier());
        self::assertSame($principal, $input->principalIdentifier());
        self::assertSame($image, $input->imageIdentifier());
    }
}
