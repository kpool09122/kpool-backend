<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::create('analyze_wiki_daily_collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('day');
            $table->string('dataset', 8);
            $table->string('status', 16);
            $table->timestampTz('collected_at')->nullable();
            $table->string('classification_version', 32)->nullable();
            $table->string('schema_version', 16)->nullable();
            $table->unique(['day', 'dataset'], 'wiki_daily_collection_day_dataset');
        });

        // Analytics survives source Wiki deletion; language-specific Wiki UUID is the identity.
        Schema::create('analyze_wiki_daily_traffic', function (Blueprint $table): void {
            $table->foreignUuid('collection_id')->constrained('analyze_wiki_daily_collections')->cascadeOnDelete();
            $table->uuid('wiki_identifier');
            $table->unsignedBigInteger('total');
            $table->jsonb('breakdown');
            $table->jsonb('quality');
            $table->string('status', 16);
            $table->primary(['collection_id', 'wiki_identifier'], 'wiki_daily_traffic_key');
            $table->index('wiki_identifier');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analyze_wiki_daily_traffic');
        Schema::dropIfExists('analyze_wiki_daily_collections');
    }
};
