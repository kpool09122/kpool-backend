<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Domain\Exception;

use DomainException;
use Throwable;

class ImageInUseException extends DomainException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('The advertisement image is used by an advertisement or an advertisement request.', 0, $previous);
    }
}
