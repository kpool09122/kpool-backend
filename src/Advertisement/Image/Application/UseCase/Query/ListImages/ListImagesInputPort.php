<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Query\ListImages;

use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface ListImagesInputPort
{
    public function accountIdentifier(): AccountIdentifier;

    public function principalIdentifier(): PrincipalIdentifier;

    public function cursor(): ?string;

    public function perPage(): int;
}
