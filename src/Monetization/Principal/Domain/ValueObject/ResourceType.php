<?php

declare(strict_types=1);

namespace Source\Monetization\Principal\Domain\ValueObject;

enum ResourceType: string
{
    case PREPAID_TOP_UP = 'prepaid_top_up';
    case PRINCIPAL_GROUP = 'principal_group';
    case PAYMENT_METHOD = 'payment_method';
    case BANK_ACCOUNT = 'bank_account';
}
