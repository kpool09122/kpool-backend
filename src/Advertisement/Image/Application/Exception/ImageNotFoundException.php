<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\Exception;

use RuntimeException;
use Throwable;

class ImageNotFoundException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Advertisement image not found.', 0, $previous);
    }
}
