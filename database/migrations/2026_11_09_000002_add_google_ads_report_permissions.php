<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) return;

        foreach (['ver', 'descargar_pdf'] as $action) {
            $name = 'leadsya.reportes_google_ads.'.$action;
            DB::table('permissions')->insertOrIgnore([
                'name' => $name,
                'module' => 'leadsya',
                'resource' => 'reportes_google_ads',
                'action' => $action,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('roles') && Schema::hasTable('permission_role')) {
            $permissionIds = DB::table('permissions')->where('resource', 'reportes_google_ads')->pluck('id');
            $roleIds = DB::table('roles')->where('is_super_admin', true)
                ->orWhereIn('slug', ['super_administrador', 'super-administrador'])->pluck('id');
            foreach ($roleIds as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
            if (Schema::hasTable('role_user') && Schema::hasTable('permission_user')) {
                DB::table('role_user')->whereIn('role_id', $roleIds)->pluck('user_id')->unique()->each(function ($userId) use ($permissionIds): void {
                    foreach ($permissionIds as $permissionId) {
                        DB::table('permission_user')->insertOrIgnore(['user_id' => $userId, 'permission_id' => $permissionId]);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) return;
        $ids = DB::table('permissions')->where('resource', 'reportes_google_ads')->pluck('id');
        if (Schema::hasTable('permission_role')) DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('permission_user')) DB::table('permission_user')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
