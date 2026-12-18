<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\ValueObject;

enum AdvertisementStatus: string
{
    case ACTIVE = 'active';
    case STOPPED = 'stopped';
}
