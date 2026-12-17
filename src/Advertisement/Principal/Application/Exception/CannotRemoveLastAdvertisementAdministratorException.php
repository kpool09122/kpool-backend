<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Application\Exception;

use RuntimeException;
use Throwable;

class CannotRemoveLastAdvertisementAdministratorException extends RuntimeException
{
    public function __construct(
        string $message = 'Cannot remove the last reachable Advertisement administrator.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
