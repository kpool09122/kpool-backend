<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Service;

use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;

interface PrepaidTopUpGatewayInterface
{
    /** @throws PrepaidTopUpGatewayException|InvalidPaymentMethodException */
    public function startOrResume(PrepaidTopUp $topUp): TopUpPaymentResult;
}
