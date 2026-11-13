<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('campaign_daily_budgets', 'budget_month')) {
            Schema::table('campaign_daily_budgets', function (Blueprint $table): void {
                $table->date('budget_month')->nullable()->after('currency_code');
                $table->dropUnique('campaign_daily_budget_customer_campaign_unique');
            });

            foreach (DB::table('campaign_daily_budgets')->whereNull('budget_month')->select(['id', 'created_at'])->cursor() as $row) {
                $month = $row->created_at
                    ? Carbon::parse($row->created_at)->startOfMonth()->toDateString()
                    : now()->startOfMonth()->toDateString();
                DB::table('campaign_daily_budgets')->where('id', $row->id)->update(['budget_month' => $month]);
            }

            Schema::table('campaign_daily_budgets', function (Blueprint $table): void {
                $table->unique(
                    ['customer_id', 'platform', 'account_id', 'campaign_id', 'budget_month'],
                    'campaign_daily_budget_customer_campaign_month_unique'
                );
            });
        }

        $createHistoryTable = ! Schema::hasTable('campaign_daily_budget_histories');
        if ($createHistoryTable) {
            Schema::create('campaign_daily_budget_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('campaign_daily_budget_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 20);
                $table->decimal('old_amount', 18, 2)->nullable();
                $table->decimal('new_amount', 18, 2);
                $table->timestamps();
                $table->index(['campaign_daily_budget_id', 'created_at'], 'campaign_daily_budget_history_created_index');
            });

            foreach (DB::table('campaign_daily_budgets')->select([
                'id', 'created_by', 'updated_by', 'amount', 'created_at', 'updated_at',
            ])->cursor() as $budget) {
                DB::table('campaign_daily_budget_histories')->insert([
                    'campaign_daily_budget_id' => $budget->id,
                    'user_id' => $budget->updated_by ?: $budget->created_by,
                    'action' => 'migrated',
                    'old_amount' => null,
                    'new_amount' => $budget->amount,
                    'created_at' => $budget->updated_at ?: $budget->created_at ?: now(),
                    'updated_at' => $budget->updated_at ?: $budget->created_at ?: now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_daily_budget_histories');
        // Keep the monthly key and data intact; collapsing month records would discard budget history.
    }
};
