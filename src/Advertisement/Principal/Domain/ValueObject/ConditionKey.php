<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\ValueObject;

enum ConditionKey: string
{
    case RESOURCE_ACCOUNT_ID = 'resource:accountId';
}
