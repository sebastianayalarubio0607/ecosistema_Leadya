<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DASHBOARDS = ['dashboard_general', 'dashboard_gerencial'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $trafficker = DB::table('roles')->where('slug', 'trafficker')->value('id');
            foreach (['ver', 'exportar'] as $action) {
                $legacy = DB::table('permissions')->where('name', 'leadsya.dashboards.'.$action)->value('id');
                foreach (self::DASHBOARDS as $resource) {
                    $id = $this->permission($resource, $action);
                    if ($legacy) {
                        $this->copyAssignments($legacy, $id, exceptRole: $action === 'exportar' ? $trafficker : null);
                    }
                    if ($action === 'ver' && $trafficker) {
                        DB::table('permission_role')->insertOrIgnore(['role_id' => $trafficker, 'permission_id' => $id]);
                        $members = DB::table('role_user')->where('role_id', $trafficker)->select('user_id')->selectRaw('?, 1', [$id]);
                        DB::table('permission_user')->insertOrIgnoreUsing(['user_id', 'permission_id', 'is_role_default'], $members);
                        DB::table('permission_user_denials')->where('permission_id', $id)
                            ->whereIn('user_id', DB::table('role_user')->select('user_id')->where('role_id', $trafficker))->delete();
                    }
                }
                if ($legacy) {
                    DB::table('permissions')->where('id', $legacy)->delete();
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (['ver', 'exportar'] as $action) {
                $ids = array_map(fn ($resource) => $this->permission($resource, $action), self::DASHBOARDS);
                $legacy = $this->permission('dashboards', $action);
                // A combined grant is safe only when both dashboards were granted.
                $this->copyAssignments($ids[0], $legacy, alsoRequired: $ids[1]);
                DB::table('permissions')->whereIn('id', $ids)->delete();
            }
        });
    }

    private function permission(string $resource, string $action): int
    {
        $name = 'leadsya.'.$resource.'.'.$action;
        DB::table('permissions')->insertOrIgnore([
            'name' => $name, 'module' => 'leadsya', 'resource' => $resource, 'action' => $action,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return (int) DB::table('permissions')->where('name', $name)->value('id');
    }

    private function copyAssignments(int $from, int $to, ?int $exceptRole = null, ?int $alsoRequired = null): void
    {
        foreach (['permission_role' => 'role_id', 'permission_user' => 'user_id', 'permission_user_denials' => 'user_id'] as $table => $owner) {
            $source = DB::table($table)->where('permission_id', $from)->select($owner)->selectRaw('?', [$to]);
            $columns = [$owner, 'permission_id'];
            if ($table === 'permission_user') {
                $columns[] = 'is_role_default';
                $source->addSelect('is_role_default');
            }
            if ($alsoRequired !== null) {
                if ($table === 'permission_user_denials') {
                    $source->orWhere('permission_id', $alsoRequired);
                } else {
                    $source->whereIn($owner, DB::table($table)->select($owner)->where('permission_id', $alsoRequired));
                }
            }
            if ($exceptRole !== null && $table === 'permission_role') {
                $source->where('role_id', '<>', $exceptRole);
            }
            if ($exceptRole !== null && $table === 'permission_user') {
                $members = DB::table('role_user')->where('role_id', $exceptRole)->select('user_id');
                $source->where(fn ($q) => $q->where('is_role_default', false)->orWhereNotIn('user_id', $members));
            }
            DB::table($table)->insertOrIgnoreUsing($columns, $source);
        }
    }
};
