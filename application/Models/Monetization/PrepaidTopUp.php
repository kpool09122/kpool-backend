<?php

declare(strict_types=1);

namespace Application\Models\Monetization;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Override;

/**
 * @property string $id
 * @property string $account_id
 * @property string $monetization_account_id
 * @property string $payment_method_id
 * @property int $amount
 * @property string $currency
 * @property string $idempotency_key
 * @property string $account_snapshot_id
 * @property string $payment_customer_id
 * @property string $external_payment_method_id
 * @property ?string $payment_intent_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['id', 'account_id', 'monetization_account_id', 'payment_method_id', 'amount', 'currency', 'idempotency_key', 'account_snapshot_id', 'payment_customer_id', 'external_payment_method_id', 'payment_intent_id', 'created_at'])]
#[Table(name: 'monetization_prepaid_top_ups', keyType: 'string')]
class PrepaidTopUp extends Model
{
    #[Override]
    public $incrementing = false;

    #[Override]
    protected function casts(): array
    {
        return ['amount' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
    }
}
