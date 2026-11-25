<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_operating_schedules', function (Blueprint $table): void {
            $table->date('start_date')->nullable()->after('weekdays');
            $table->date('end_date')->nullable()->after('start_date');
            $table->decimal('allocation_percent', 7, 2)->default(0)->after('end_date');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_operating_schedules', function (Blueprint $table): void {
            $table->dropColumn(['start_date', 'end_date', 'allocation_percent']);
        });
    }
};
