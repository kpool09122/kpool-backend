<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\UploadImage;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface UploadImageInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function principalIdentifier(): PrincipalIdentifier;

    public function base64EncodedImage(): string;
}
