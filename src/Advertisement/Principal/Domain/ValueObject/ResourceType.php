<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\ValueObject;

enum ResourceType: string
{
    case ADVERTISEMENT = 'advertisement';
    case IMAGE = 'image';
    case PRINCIPAL_GROUP = 'principal_group';
}
