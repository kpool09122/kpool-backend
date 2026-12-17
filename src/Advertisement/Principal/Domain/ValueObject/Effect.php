<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\ValueObject;

enum Effect: string
{
    case ALLOW = 'allow';
    case DENY = 'deny';
}
