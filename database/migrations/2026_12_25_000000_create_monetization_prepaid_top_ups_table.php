<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('monetization_prepaid_top_ups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('monetization_account_id')->constrained('monetization_accounts')->restrictOnDelete();
            $table->uuid('payment_method_id');
            $table->bigInteger('amount');
            $table->string('currency', 3);
            $table->string('idempotency_key', 128);
            $table->foreignUuid('account_snapshot_id')->constrained('account_snapshots')->restrictOnDelete();
            $table->string('payment_customer_id');
            $table->string('external_payment_method_id');
            $table->string('payment_intent_id')->nullable()->unique();
            $table->timestampsTz();
            $table->unique(['account_id', 'idempotency_key'], 'prepaid_top_ups_account_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monetization_prepaid_top_ups');
    }
};
