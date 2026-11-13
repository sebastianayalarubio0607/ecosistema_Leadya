<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_google_analytics_property')) {
            Schema::create('customer_google_analytics_property', function (Blueprint $table): void {
                $table->foreignId('customer_id');
                $table->foreign('customer_id', 'cga_property_customer_fk')->references('id')->on('customers')->cascadeOnDelete();
                $table->foreignId('google_analytics_property_id');
                $table->foreign('google_analytics_property_id', 'cga_property_asset_fk')->references('id')->on('google_analytics_properties')->cascadeOnDelete();
                $table->timestamps();
                $table->primary(['customer_id', 'google_analytics_property_id'], 'cust_ga_property_pk');
                $table->index(['google_analytics_property_id', 'customer_id'], 'ga_property_cust_idx');
            });
        }

        if (! Schema::hasTable('customer_google_tag_manager_container')) {
            Schema::create('customer_google_tag_manager_container', function (Blueprint $table): void {
                $table->foreignId('customer_id');
                $table->foreign('customer_id', 'cgtm_customer_fk')->references('id')->on('customers')->cascadeOnDelete();
                $table->foreignId('google_tag_manager_container_id');
                $table->foreign('google_tag_manager_container_id', 'cgtm_container_fk')->references('id')->on('google_tag_manager_containers')->cascadeOnDelete();
                $table->timestamps();
                $table->primary(['customer_id', 'google_tag_manager_container_id'], 'cust_gtm_container_pk');
                $table->index(['google_tag_manager_container_id', 'customer_id'], 'gtm_container_cust_idx');
            });
        }

        $this->backfillLegacyAssignments(
            'google_analytics_properties',
            'customer_google_analytics_property',
            'google_analytics_property_id'
        );
        $this->backfillLegacyAssignments(
            'google_tag_manager_containers',
            'customer_google_tag_manager_container',
            'google_tag_manager_container_id'
        );
    }

    public function down(): void
    {
        // Keep pivot data on rollback to avoid deleting customer-resource assignments.
    }

    private function backfillLegacyAssignments(string $sourceTable, string $pivotTable, string $assetPivotKey): void
    {
        if (! Schema::hasTable($sourceTable) || ! Schema::hasColumn($sourceTable, 'customer_id')) {
            return;
        }

        DB::table($sourceTable)
            ->whereNotNull('customer_id')
            ->orderBy('id')
            ->chunkById(500, function ($assets) use ($pivotTable, $assetPivotKey): void {
                foreach ($assets as $asset) {
                    DB::table($pivotTable)->insertOrIgnore([
                        'customer_id' => $asset->customer_id,
                        $assetPivotKey => $asset->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }
};
