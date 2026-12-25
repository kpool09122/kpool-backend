<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Domain\Repository;

use LogicException;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

interface PrepaidTopUpRepositoryInterface
{
    public function findByKey(AccountIdentifier $accountIdentifier, TopUpIdempotencyKey $idempotencyKey): ?PrepaidTopUp;

    public function createOrFind(PrepaidTopUp $topUp): PrepaidTopUp;

    /** @throws LogicException */
    public function recordPaymentIntent(PrepaidTopUpIdentifier $topUpIdentifier, StripePaymentIntentId $paymentIntentId): void;
}
