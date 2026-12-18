<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Domain\ValueObject;

enum AdvertisementRequestStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
}
