<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\ValueObject;

enum WikiTrafficDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
}
