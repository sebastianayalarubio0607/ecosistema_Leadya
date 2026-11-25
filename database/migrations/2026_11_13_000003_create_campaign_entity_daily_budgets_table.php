<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('campaign_entity_daily_budgets')) {
            Schema::create('campaign_entity_daily_budgets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $table->string('platform', 20);
                $table->string('account_id', 64);
                $table->string('campaign_id', 64);
                $table->string('entity_type', 20); // group | ad
                $table->string('entity_id', 64);
                $table->string('entity_name');
                $table->date('budget_month');
                $table->decimal('amount', 15, 2);
                $table->string('currency_code', 10)->default('COP');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(
                    ['customer_id', 'platform', 'account_id', 'campaign_id', 'entity_type', 'entity_id', 'budget_month'],
                    'campaign_entity_daily_budget_unique'
                );
                $table->index(['customer_id', 'budget_month', 'platform'], 'campaign_entity_daily_cust_month_plat_idx');
            });
        } elseif (! Schema::hasIndex('campaign_entity_daily_budgets', ['customer_id', 'budget_month', 'platform'])) {
            // The table may already exist if MySQL created it before a previous index operation failed.
            Schema::table('campaign_entity_daily_budgets', function (Blueprint $table): void {
                $table->index(['customer_id', 'budget_month', 'platform'], 'campaign_entity_daily_cust_month_plat_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_entity_daily_budgets');
    }
};
