<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview;

use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

readonly class GetImagePreviewInput implements GetImagePreviewInputPort
{
    public function __construct(private AccountIdentifier $accountIdentifier, private PrincipalIdentifier $principalIdentifier, private ImageIdentifier $imageIdentifier)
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

    public function imageIdentifier(): ImageIdentifier
    {
        return $this->imageIdentifier;
    }
}
