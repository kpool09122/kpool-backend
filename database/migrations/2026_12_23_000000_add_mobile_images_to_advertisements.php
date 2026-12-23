<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        foreach (['advertisements', 'advertisement_requests'] as $name) {
            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->uuid('mobile_image_id')->nullable();
                $table->index(['mobile_image_id', 'account_id'], $name . '_mobile_image_account_index');
                $table->foreign(['mobile_image_id', 'account_id'], $name . '_mobile_image_account_fk')
                    ->references(['id', 'account_id'])->on('advertisement_images')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['advertisement_requests', 'advertisements'] as $name) {
            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->dropForeign($name . '_mobile_image_account_fk');
                $table->dropIndex($name . '_mobile_image_account_index');
                $table->dropColumn('mobile_image_id');
            });
        }
    }
};
