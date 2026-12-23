<?php

declare(strict_types=1);

use App\Services\Ai\AiProviderConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Dahl provider was removed. Its saved row, with the API key, goes too; when
 * it was the active one, the default provider takes over if it was set up.
 */
return new class extends Migration
{
    public function up(): void
    {
        $wasActive = DB::table('ai_settings')->where('provider', 'dahl')->where('is_active', true)->exists();

        DB::table('ai_settings')->where('provider', 'dahl')->delete();

        if ($wasActive) {
            DB::table('ai_settings')
                ->where('provider', AiProviderConfig::DEFAULT_PROVIDER)
                ->limit(1)
                ->update(['is_active' => true]);
        }
    }

    public function down(): void
    {
        // The key is gone; there is nothing to restore.
    }
};
