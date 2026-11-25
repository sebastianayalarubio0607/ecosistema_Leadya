<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_budget_distributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('budget_month');
            $table->decimal('total_amount', 18, 2);
            $table->string('currency_code', 3);
            $table->json('excluded_platforms');
            $table->timestamps();
            $table->unique(['customer_id', 'budget_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_budget_distributions');
    }
};
