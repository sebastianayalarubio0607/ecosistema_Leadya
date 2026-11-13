<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_integrations', function (Blueprint $table): void {
            if (! Schema::hasColumn('lead_integrations', 'is_reprocessed')) {
                $table->boolean('is_reprocessed')->default(false);
            }
            if (! Schema::hasColumn('lead_integrations', 'reprocess_count')) {
                $table->unsignedInteger('reprocess_count')->default(0);
            }
            if (! Schema::hasColumn('lead_integrations', 'last_reprocessed_at')) {
                $table->timestamp('last_reprocessed_at')->nullable();
            }
            if (! Schema::hasColumn('lead_integrations', 'reprocessed_by')) {
                $table->foreignId('reprocessed_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('lead_integrations', function (Blueprint $table): void {
            if (Schema::hasColumn('lead_integrations', 'reprocessed_by')) {
                $table->dropConstrainedForeignId('reprocessed_by');
            }
            foreach (['last_reprocessed_at', 'reprocess_count', 'is_reprocessed'] as $column) {
                if (Schema::hasColumn('lead_integrations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
