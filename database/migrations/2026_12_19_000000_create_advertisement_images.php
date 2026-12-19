<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('advertisement_principals', static function (Blueprint $table): void {
            $table->unique(['id', 'account_id'], 'advertisement_principals_id_account_unique');
        });
        Schema::create('advertisement_images', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('account_id');
            $table->text('image_path');
            $table->uuid('uploader_id');
            $table->timestampTz('uploaded_at');
            $table->unique(['id', 'account_id'], 'advertisement_images_id_account_unique');
            $table->index(['account_id', 'uploaded_at', 'id'], 'advertisement_images_account_order_index');
            $table->foreign('account_id')->references('id')->on('accounts')->restrictOnDelete();
            $table->foreign(['uploader_id', 'account_id'], 'advertisement_images_uploader_account_fk')
                ->references(['id', 'account_id'])->on('advertisement_principals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisement_images');
        Schema::table('advertisement_principals', static function (Blueprint $table): void {
            $table->dropUnique('advertisement_principals_id_account_unique');
        });
    }
};
