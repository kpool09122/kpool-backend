<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE monetization_accounts AS account
            SET capabilities = '["purchase"]', updated_at = CURRENT_TIMESTAMP
            WHERE account.capabilities::jsonb = '[]'::jsonb
              AND EXISTS (
                  SELECT 1
                  FROM monetization_principals AS principal
                  WHERE principal.account_id = account.account_id
              )
            SQL);
    }

    public function down(): void
    {
        // An account may have purchased something since the capability was assigned.
    }
};
