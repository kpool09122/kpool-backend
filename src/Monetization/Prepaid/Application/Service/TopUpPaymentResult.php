<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\Service;

use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;

readonly class TopUpPaymentResult
{
    public function __construct(
        public StripePaymentIntentId $paymentIntentId,
        public TopUpPaymentStatus $status,
        public ?string $clientSecret = null,
    ) {
    }
}
