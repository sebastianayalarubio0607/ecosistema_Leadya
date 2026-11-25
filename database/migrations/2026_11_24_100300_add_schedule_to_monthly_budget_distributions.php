<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_budget_distributions', function (Blueprint $table): void {
            $table->json('schedule')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('monthly_budget_distributions', function (Blueprint $table): void {
            $table->dropColumn('schedule');
        });
    }
};
