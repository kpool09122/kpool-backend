<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\OnboardSeller;

use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Domain\Exception\CapabilityAlreadyGrantedException;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;

interface OnboardSellerInterface
{
    /**
     * @param OnboardSellerInputPort $input
     * @param OnboardSellerOutputPort $output
     * @return void
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     * @throws CapabilityAlreadyGrantedException
     * @throws StripeConnectException
     */
    public function process(OnboardSellerInputPort $input, OnboardSellerOutputPort $output): void;
}
