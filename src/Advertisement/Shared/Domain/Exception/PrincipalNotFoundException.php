<?php

declare(strict_types=1);

namespace Source\Advertisement\Shared\Domain\Exception;

use Exception;
use Throwable;

class PrincipalNotFoundException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Advertisement principal not found.', 0, $previous);
    }
}
