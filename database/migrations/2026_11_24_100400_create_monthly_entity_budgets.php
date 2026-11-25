<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_entity_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->date('budget_month');
            $table->string('account_id', 32);
            $table->string('campaign_id', 32);
            $table->string('group_id', 32)->nullable();
            $table->string('entity_type', 12);
            $table->string('entity_id', 32);
            $table->unsignedBigInteger('amount_cents');
            $table->timestamps();
            $table->unique(['customer_id', 'platform', 'budget_month', 'account_id', 'entity_type', 'entity_id'], 'monthly_entity_budget_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_entity_budgets');
    }
};
