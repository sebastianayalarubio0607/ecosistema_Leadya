<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_connectors', function (Blueprint $table) {
            $table->json('platform_bindings')->nullable();
        });
        // Antes de esta migración [] significaba usar las herramientas predeterminadas.
        DB::table('ai_connectors')->whereJsonLength('allowed_tools', 0)->update(['allowed_tools' => null]);

        Schema::table('ai_connector_query_logs', function (Blueprint $table) {
            $table->string('platform_account', 32)->nullable();
        });
        Schema::create('ai_connector_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_connector_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('access_token_id');
            $table->char('state_hash', 64)->unique();
            $table->char('identity_hash', 64);
            $table->char('execution_key', 64)->nullable()->unique();
            $table->char('fingerprint', 64);
            $table->string('tool', 80);
            $table->string('account', 32);
            $table->string('status', 24);
            $table->text('details');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_connector_changes');
        Schema::table('ai_connector_query_logs', fn (Blueprint $table) => $table->dropColumn('platform_account'));
        Schema::table('ai_connectors', fn (Blueprint $table) => $table->dropColumn('platform_bindings'));
    }
};
