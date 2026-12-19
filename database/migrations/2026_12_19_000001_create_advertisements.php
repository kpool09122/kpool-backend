<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('advertisements', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('account_id');
            $table->uuid('wiki_id');
            $table->uuid('image_id');
            $table->text('destination_url');
            $table->bigInteger('cpc');
            $table->bigInteger('budget');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->boolean('auto_renew');
            $table->string('status');
            $table->unique(['id', 'account_id', 'wiki_id'], 'advertisements_id_account_wiki_unique');
            $table->index('account_id');
            $table->index('wiki_id');
            $table->index(['image_id', 'account_id']);
            $table->foreign('account_id')->references('id')->on('accounts')->restrictOnDelete();
            $table->foreign('wiki_id')->references('id')->on('wikis')->restrictOnDelete();
            $table->foreign(['image_id', 'account_id'], 'advertisements_image_account_fk')
                ->references(['id', 'account_id'])->on('advertisement_images')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
