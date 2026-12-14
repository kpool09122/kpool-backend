<?php

declare(strict_types=1);

namespace Application\Passport\Exceptions;

use LogicException;

final class AuthorizationConnectionNotLoadedException extends LogicException
{
    public function __construct()
    {
        parent::__construct('An authorization connection must be loaded before issuing a code.');
    }
}
