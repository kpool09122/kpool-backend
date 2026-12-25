<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use Source\Monetization\Prepaid\Application\Service\TopUpPaymentResult;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;

interface StartPrepaidTopUpOutputPort
{
    public function setTopUp(PrepaidTopUp $topUp, TopUpPaymentResult $result, bool $created): void;
}
