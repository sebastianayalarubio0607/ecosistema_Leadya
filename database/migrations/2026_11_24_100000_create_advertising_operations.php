<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertising_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('actor_user_id');
            $table->string('actor_name');
            $table->unsignedBigInteger('customer_id');
            $table->string('platform', 12);
            $table->string('account', 32);
            $table->string('resource', 40);
            $table->string('resource_id', 120)->nullable();
            $table->string('page_id', 32)->nullable();
            $table->string('action', 24);
            $table->string('status', 24);
            $table->longText('command')->nullable();
            $table->longText('before')->nullable();
            $table->longText('after')->nullable();
            $table->string('provider_request_id', 140)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('alert_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
            $table->index(['actor_user_id', 'read_at', 'alert_at']);
            $table->index(['status', 'updated_at']);
        });

        foreach (['ver', 'crear', 'actualizar', 'publicar', 'activar', 'pausar', 'eliminar', 'auditoria'] as $action) {
            DB::table('permissions')->insertOrIgnore([
                'name' => 'leadsya.gestion_publicitaria.'.$action,
                'module' => 'leadsya',
                'resource' => 'gestion_publicitaria',
                'action' => $action,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('advertising_operations');
    }
};
