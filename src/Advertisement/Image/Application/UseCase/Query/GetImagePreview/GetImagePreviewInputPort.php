<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview;

use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface GetImagePreviewInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function principalIdentifier(): PrincipalIdentifier;

    public function imageIdentifier(): ImageIdentifier;
}
