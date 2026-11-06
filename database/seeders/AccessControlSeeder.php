<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl\PermissionCatalog;
use Illuminate\Database\Seeder;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $bootstrapEmails = ['sebastian.ayala@leadsya.com', 'edwin.hernandez@leadsya.com'];
        $bootstrapUsers = User::query()->whereRaw('LOWER(email) IN (?, ?)', $bootstrapEmails)->get();
        if ($bootstrapUsers->count() !== count($bootstrapEmails)) {
            throw new \RuntimeException('Verifica que existan las cuentas sebastian.ayala@leadsya.com y edwin.hernandez@leadsya.com antes de asignar los Superadministradores iniciales.');
        }

        app(PermissionCatalog::class)->seed();

        $roles = [
            ['name' => 'Superadministrador', 'slug' => 'super_administrador', 'is_super_admin' => true],
            ['name' => 'Administrador', 'slug' => 'administrador', 'is_super_admin' => false],
            ['name' => 'Trafficker', 'slug' => 'trafficker', 'is_super_admin' => false],
            ['name' => 'Cliente', 'slug' => 'cliente', 'is_super_admin' => false],
        ];

        foreach ($roles as $definition) {
            $role = Role::query()->updateOrCreate(['slug' => $definition['slug']], $definition + ['is_system' => true]);
            // Seed a role's default permission template only on first creation so rerunning
            // the seeder never overwrites permission choices made in the administration UI.
            if (! $role->wasRecentlyCreated) {
                continue;
            }

            $defaults = config('access_control.role_defaults.'.$role->slug, []);
            if ($defaults === '*') {
                $defaults = Permission::query()->pluck('id')->all();
                $role->permissions()->sync($defaults);
            } elseif ($defaults === '@customer_views') {
                $role->permissions()->sync(Permission::query()
                    ->where('action', 'ver')
                    ->whereNotIn('resource', [
                        'usuarios', 'roles', 'permisos',
                        'meta_ad_account_subscription_jobs', 'meta_whatsapp_subscription_jobs', 'meta_page_subscription_jobs',
                    ])
                    ->pluck('id')->all());
            } else {
                $role->permissions()->sync(Permission::query()
                    ->whereIn('name', collect($defaults)->map(fn ($name) => PermissionCatalog::PREFIX.'.'.$name))
                    ->pluck('id')->all());
            }
        }

        // Grant the requested permanent administrator role only to matching existing accounts.
        foreach ($bootstrapUsers as $user) {
            $user->roles()->syncWithoutDetaching([Role::query()->where('slug', 'super_administrador')->value('id')]);
            $user->permissions()->sync(Permission::query()->pluck('id')->all());
            $user->forceFill(['estado_suscripcion' => true])->save();
        }
    }
}
