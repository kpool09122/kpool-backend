<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\Exception;

use RuntimeException;
use Throwable;

class WikiNotFoundException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Wiki not found.', 0, $previous);
    }
}
