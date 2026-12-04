<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_connectors', function (Blueprint $table) {
            $table->boolean('delivery_all_customers')->default(false);
        });
        Schema::table('ai_connector_oauth_authorization_codes', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_customer_id')->nullable();
        });
        Schema::table('ai_connector_access_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_customer_id')->nullable();
            $table->foreignId('delivery_user_id')->nullable()->constrained('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_connector_access_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_user_id');
            $table->dropColumn('delivery_customer_id');
        });
        Schema::table('ai_connector_oauth_authorization_codes', fn (Blueprint $table) => $table->dropColumn('delivery_customer_id'));
        Schema::table('ai_connectors', fn (Blueprint $table) => $table->dropColumn('delivery_all_customers'));
    }
};
