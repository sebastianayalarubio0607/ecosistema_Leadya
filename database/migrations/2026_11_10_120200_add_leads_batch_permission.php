<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')->insertOrIgnore([
            'name' => 'leadsya.leads_module.procesar_lote',
            'module' => 'leadsya',
            'resource' => 'leads_module',
            'action' => 'procesar_lote',
            'description' => 'Procesar varios leads en una integración por lotes.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep permission definitions and assignments intact on rollback.
    }
};
