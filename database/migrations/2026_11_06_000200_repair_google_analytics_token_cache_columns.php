<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('google_ads_credentials')) {
            return;
        }

        if (! Schema::hasColumn('google_ads_credentials', 'google_analytics_access_token')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->longText('google_analytics_access_token')->nullable();
            });
        }

        if (! Schema::hasColumn('google_ads_credentials', 'google_analytics_access_token_expires_at')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->timestamp('google_analytics_access_token_expires_at')->nullable();
            });
        }

        if (! Schema::hasColumn('google_ads_credentials', 'google_analytics_last_synced_at')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->timestamp('google_analytics_last_synced_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Intentionally keep these nullable cache columns to preserve stored token data.
    }
};
