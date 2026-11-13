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

        foreach ([
            ['name' => 'leadsya.leads_module.ver', 'resource' => 'leads_module', 'action' => 'ver', 'description' => 'Acceder al módulo de leads.'],
            ['name' => 'leadsya.leads_module.reprocesar_integracion', 'resource' => 'leads_module', 'action' => 'reprocesar_integracion', 'description' => 'Reprocesar un lead en una integración fallida.'],
        ] as $permission) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $permission['name'],
                'module' => 'leadsya',
                'resource' => $permission['resource'],
                'action' => $permission['action'],
                'description' => $permission['description'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep permission definitions and assignments intact on rollback.
    }
};
