<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Infrastructure\Repository;

use Application\Models\Monetization\PrepaidTopUp as PrepaidTopUpModel;
use LogicException;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotIdentifier;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\Repository\PrepaidTopUpRepositoryInterface;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;

class PrepaidTopUpRepository implements PrepaidTopUpRepositoryInterface
{
    public function findByKey(AccountIdentifier $accountIdentifier, TopUpIdempotencyKey $idempotencyKey): ?PrepaidTopUp
    {
        $model = PrepaidTopUpModel::query()->where('account_id', (string) $accountIdentifier)->where('idempotency_key', (string) $idempotencyKey)->first();

        return $model === null ? null : $this->toEntity($model);
    }

    public function createOrFind(PrepaidTopUp $topUp): PrepaidTopUp
    {
        $model = PrepaidTopUpModel::query()->createOrFirst([
            'account_id' => (string) $topUp->accountIdentifier(),
            'idempotency_key' => (string) $topUp->idempotencyKey(),
        ], [
            'id' => (string) $topUp->topUpIdentifier(),
            'monetization_account_id' => (string) $topUp->monetizationAccountIdentifier(),
            'payment_method_id' => (string) $topUp->paymentMethodIdentifier(),
            'amount' => $topUp->money()->amount(),
            'currency' => $topUp->money()->currency()->value,
            'account_snapshot_id' => (string) $topUp->snapshotIdentifier(),
            'payment_customer_id' => (string) $topUp->paymentCustomerId(),
            'external_payment_method_id' => (string) $topUp->externalPaymentMethodId(),
            'created_at' => $topUp->createdAt(),
        ]);

        return $this->toEntity($model);
    }

    /** @throws LogicException */
    public function recordPaymentIntent(PrepaidTopUpIdentifier $topUpIdentifier, StripePaymentIntentId $paymentIntentId): void
    {
        $updated = PrepaidTopUpModel::query()->whereKey((string) $topUpIdentifier)
            ->where(fn ($query) => $query->whereNull('payment_intent_id')->orWhere('payment_intent_id', (string) $paymentIntentId))
            ->update(['payment_intent_id' => (string) $paymentIntentId]);
        if ($updated !== 1) {
            throw new LogicException('Top-up payment intent association cannot be replaced.');
        }
    }

    private function toEntity(PrepaidTopUpModel $model): PrepaidTopUp
    {
        return new PrepaidTopUp(
            new PrepaidTopUpIdentifier($model->id),
            new AccountIdentifier($model->account_id),
            new MonetizationAccountIdentifier($model->monetization_account_id),
            new PaymentMethodIdentifier($model->payment_method_id),
            new Money($model->amount, Currency::from($model->currency)),
            new TopUpIdempotencyKey($model->idempotency_key),
            new AccountSnapshotIdentifier($model->account_snapshot_id),
            new PaymentCustomerId($model->payment_customer_id),
            new ExternalPaymentMethodId($model->external_payment_method_id),
            $model->created_at->toDateTimeImmutable(),
            $model->payment_intent_id === null ? null : new StripePaymentIntentId($model->payment_intent_id),
        );
    }
}
