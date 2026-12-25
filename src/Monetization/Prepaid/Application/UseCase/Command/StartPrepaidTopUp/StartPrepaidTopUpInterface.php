<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Prepaid\Application\Exception\ApprovedSnapshotRequiredException;
use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Application\Exception\TopUpAmountOutOfRangeException;
use Source\Monetization\Prepaid\Application\Exception\TopUpConfigurationException;
use Source\Monetization\Prepaid\Application\Exception\TopUpIdempotencyConflictException;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;

interface StartPrepaidTopUpInterface
{
    /**
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     * @throws InvalidPaymentMethodException
     * @throws ApprovedSnapshotRequiredException
     * @throws TopUpIdempotencyConflictException
     * @throws TopUpAmountOutOfRangeException
     * @throws TopUpConfigurationException
     * @throws PrepaidTopUpGatewayException
     */
    public function process(StartPrepaidTopUpInputPort $input, StartPrepaidTopUpOutputPort $output): void;
}
