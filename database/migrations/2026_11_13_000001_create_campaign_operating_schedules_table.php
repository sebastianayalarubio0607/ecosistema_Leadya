<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_operating_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('account_id', 64);
            $table->string('campaign_id', 64);
            $table->string('campaign_name');
            $table->date('budget_month');
            $table->json('weekdays');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['customer_id', 'platform', 'account_id', 'campaign_id', 'budget_month'],
                'campaign_operating_schedule_customer_campaign_month_unique'
            );
            $table->index(['customer_id', 'budget_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_operating_schedules');
    }
};
