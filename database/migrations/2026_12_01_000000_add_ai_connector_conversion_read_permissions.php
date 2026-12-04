<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ACTIONS = ['consultar_envios_meta', 'consultar_envios_google_ads'];

    public function up(): void
    {
        foreach (self::ACTIONS as $action) {
            DB::table('permissions')->insertOrIgnore([
                'name' => 'leadsya.conectores_ia.'.$action,
                'module' => 'leadsya',
                'resource' => 'conectores_ia',
                'action' => $action,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('module', 'leadsya')
            ->where('resource', 'conectores_ia')->whereIn('action', self::ACTIONS)->delete();
    }
};
