<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->date('budget_month');
            $table->decimal('amount', 18, 2);
            $table->string('currency_code', 3);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'platform', 'budget_month'], 'monthly_budget_customer_platform_month_unique');
            $table->index(['platform', 'budget_month']);
        });

        Schema::create('monthly_budget_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monthly_budget_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamps();
            $table->index(['monthly_budget_id', 'created_at']);
        });

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $permissions = [
                'leadsya.presupuestos.ver', 'leadsya.presupuestos.crear', 'leadsya.presupuestos.editar',
                'leadsya.presupuestos.modificar_mes', 'leadsya.presupuestos.modificar_meses_anteriores',
                'leadsya.reportes_inversion_general.ver', 'leadsya.reportes_inversion_general.descargar_pdf',
                'leadsya.reportes_inversion_cliente.ver', 'leadsya.reportes_inversion_cliente.descargar_pdf',
            ];
            foreach ($permissions as $name) {
                [$module, $resource, $action] = explode('.', $name);
                DB::table('permissions')->insertOrIgnore([
                    'name' => $name, 'module' => $module, 'resource' => $resource, 'action' => $action,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $superRoleIds = DB::table('roles')->where('is_super_admin', true)
                ->orWhereIn('slug', ['super_administrador', 'super-administrador'])->pluck('id');
            foreach (DB::table('permissions')->whereIn('name', $permissions)->pluck('id') as $permissionId) {
                foreach ($superRoleIds as $roleId) {
                    DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
                DB::table('role_user')->whereIn('role_id', $superRoleIds)->pluck('user_id')->unique()->each(
                    fn ($userId) => DB::table('permission_user')->insertOrIgnore(['user_id' => $userId, 'permission_id' => $permissionId])
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_budget_histories');
        Schema::dropIfExists('monthly_budgets');
    }
};
