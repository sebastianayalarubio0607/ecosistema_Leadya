<?php

namespace Tests\Feature;

use App\Http\Services\GeneralLeads\GeneralLeadsFilters;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeadDashboardPermissionsTest extends TestCase
{
    public function test_existing_trafficker_can_view_both_dashboards_and_each_export_is_assignable(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table',
            '2025_04_25_210705_create_customers_table',
            '2026_11_04_000000_create_access_control_tables',
            '2026_11_05_000000_track_role_permission_assignments',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $user = User::factory()->create()->refresh();
        $role = DB::table('roles')->insertGetId(['name' => 'Trafficker', 'slug' => 'trafficker']);
        DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $user->id]);
        $legacy = DB::table('permissions')->insertGetId([
            'name' => 'leadsya.dashboards.exportar', 'module' => 'leadsya', 'resource' => 'dashboards', 'action' => 'exportar',
        ]);
        DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => $legacy]);
        DB::table('permission_user')->insert(['user_id' => $user->id, 'permission_id' => $legacy, 'is_role_default' => true]);

        (require database_path('migrations/2026_11_27_000000_split_lead_dashboard_permissions.php'))->up();
        $this->withoutVite()->actingAs($user);
        foreach (['general', 'gerencial'] as $dashboard) {
            $this->assertTrue($user->hasPermission('leadsya.dashboard_'.$dashboard.'.ver'));
            $this->get(route('dashboard.'.$dashboard.'-leads.list.export'))->assertForbidden();
        }
        $this->get(route('dashboard'))->assertOk()->assertSee('Dashboard Gerencial')->assertSee('Dashboard General');
        $user->permissions()->detach(DB::table('permissions')->where('name', 'leadsya.dashboard_gerencial.ver')->value('id'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Dashboard Gerencial')->assertSee('Dashboard General');
        $this->get(route('dashboard.gerencial-leads.list'))->assertForbidden();
        $user->permissions()->attach(DB::table('permissions')->where('name', 'leadsya.dashboard_general.exportar')->value('id'));
        $this->assertTrue($user->hasPermission('leadsya.dashboard_general.exportar'));
        $this->assertFalse($user->hasPermission('leadsya.dashboard_gerencial.exportar'));

        $this->assertSame(-1, GeneralLeadsFilters::fromRequest(Request::create('/'))->customerId);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        GeneralLeadsFilters::fromRequest(Request::create('/', 'GET', ['customer_id' => 15]));
    }
}
