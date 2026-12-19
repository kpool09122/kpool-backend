<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('advertisement_requests', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('account_id');
            $table->uuid('applicant_id');
            $table->uuid('wiki_id');
            $table->uuid('advertisement_id')->nullable();
            $table->uuid('image_id');
            $table->text('destination_url');
            $table->bigInteger('cpc');
            $table->bigInteger('budget');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->boolean('auto_renew');
            $table->timestampTz('requested_at');
            $table->string('status');
            $table->uuid('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->index(['advertisement_id', 'requested_at', 'id'], 'advertisement_requests_ad_order_index');
            $table->index('account_id');
            $table->index(['applicant_id', 'account_id']);
            $table->index('wiki_id');
            $table->index(['image_id', 'account_id']);
            $table->index('reviewed_by');
            $table->foreign('account_id')->references('id')->on('accounts')->restrictOnDelete();
            $table->foreign('wiki_id')->references('id')->on('wikis')->restrictOnDelete();
            $table->foreign(['applicant_id', 'account_id'], 'advertisement_requests_applicant_account_fk')
                ->references(['id', 'account_id'])->on('advertisement_principals')->restrictOnDelete();
            $table->foreign(['image_id', 'account_id'], 'advertisement_requests_image_account_fk')
                ->references(['id', 'account_id'])->on('advertisement_images')->restrictOnDelete();
            $table->foreign(['advertisement_id', 'account_id', 'wiki_id'], 'advertisement_requests_ad_account_wiki_fk')
                ->references(['id', 'account_id', 'wiki_id'])->on('advertisements')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('advertisement_principals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisement_requests');
    }
};
