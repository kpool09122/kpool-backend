<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        foreach (['advertisements', 'advertisement_requests'] as $name) {
            DB::table($name)->whereNull('mobile_image_id')->update(['mobile_image_id' => DB::raw('image_id')]);
            Schema::table($name, static function (Blueprint $table): void {
                $table->uuid('mobile_image_id')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['advertisement_requests', 'advertisements'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->uuid('mobile_image_id')->nullable()->change();
            });
        }
    }
};
