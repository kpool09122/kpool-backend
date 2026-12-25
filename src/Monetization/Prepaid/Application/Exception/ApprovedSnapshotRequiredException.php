<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Exception;

use Exception;
use Throwable;

class ApprovedSnapshotRequiredException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('Save approved account information before charging.', 0, $previous);
    }
}
