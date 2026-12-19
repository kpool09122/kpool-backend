<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\UploadImage;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

readonly class UploadImageInput implements UploadImageInputPort
{
    public function __construct(private AccountIdentifier $accountIdentifier, private PrincipalIdentifier $principalIdentifier, private string $base64EncodedImage)
    {
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function principalIdentifier(): PrincipalIdentifier
    {
        return $this->principalIdentifier;
    }

    public function base64EncodedImage(): string
    {
        return $this->base64EncodedImage;
    }
}
