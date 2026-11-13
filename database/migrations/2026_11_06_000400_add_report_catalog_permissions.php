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
            ['name' => 'leadsya.reportes.ver', 'resource' => 'reportes', 'action' => 'ver', 'description' => 'Acceder al módulo y catálogo de reportes.'],
            ['name' => 'leadsya.reportes_trafico_pagina.descargar_pdf', 'resource' => 'reportes_trafico_pagina', 'action' => 'descargar_pdf', 'description' => 'Descargar en PDF el reporte de tráfico de página.'],
        ] as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name']],
                ['module' => 'leadsya', 'resource' => $permission['resource'], 'action' => $permission['action'], 'description' => $permission['description'], 'created_at' => now(), 'updated_at' => now()]
            );
        }

        $oldId = DB::table('permissions')->where('name', 'leadsya.reportes_trafico_pagina.ver')->value('id');
        $moduleId = DB::table('permissions')->where('name', 'leadsya.reportes.ver')->value('id');
        $pdfId = DB::table('permissions')->where('name', 'leadsya.reportes_trafico_pagina.descargar_pdf')->value('id');

        if ($oldId && $moduleId && Schema::hasTable('permission_user')) {
            $userIds = DB::table('permission_user')->where('permission_id', $oldId)->pluck('user_id');
            foreach ($userIds as $userId) {
                DB::table('permission_user')->insertOrIgnore(['user_id' => $userId, 'permission_id' => $moduleId]);
                if ($pdfId) DB::table('permission_user')->insertOrIgnore(['user_id' => $userId, 'permission_id' => $pdfId]);
            }
        }

        if ($oldId && $moduleId && Schema::hasTable('permission_role')) {
            $roleIds = DB::table('permission_role')->where('permission_id', $oldId)->pluck('role_id');
            foreach ($roleIds as $roleId) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $moduleId]);
                if ($pdfId) DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $pdfId]);
            }
        }
    }

    public function down(): void
    {
        // Keep additive permissions and assignments intact to avoid revoking access on rollback.
    }
};
