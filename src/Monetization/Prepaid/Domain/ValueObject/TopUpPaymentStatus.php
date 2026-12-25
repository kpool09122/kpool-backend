<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Domain\ValueObject;

enum TopUpPaymentStatus: string
{
    case REQUIRES_ACTION = 'requires_action';
    case PENDING = 'pending';
    case REJECTED = 'rejected';
}
