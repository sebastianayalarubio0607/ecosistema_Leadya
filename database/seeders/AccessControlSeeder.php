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
        if (! $bootstrapUsers->contains(fn (User $user) => strtolower($user->email) === 'sebastian.ayala@leadsya.com')) {
            throw new \RuntimeException('La cuenta sebastian.ayala@leadsya.com debe existir antes de asignar el Superadministrador inicial.');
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
                // New budget and investment-report permissions are granted only to
                // super administrators automatically; other roles are assigned manually.
                $rolePermissions = Permission::query()->when($role->slug !== 'super_administrador', fn ($query) => $query->whereNotIn('resource', [
                    'presupuestos', 'reportes_inversion_general', 'reportes_inversion_cliente', 'reportes_google_ads', 'reportes_meta_ads', 'gestion_publicitaria',
                ]))->pluck('id')->all();
                $defaults = $rolePermissions;
                $role->permissions()->sync($defaults);
            } elseif ($defaults === '@customer_views') {
                $role->permissions()->sync(Permission::query()
                    ->where('action', 'ver')
                    ->whereNotIn('resource', [
                        'usuarios', 'roles', 'permisos',
                        'google_ads_analytics_assets',
                        'meta_ad_account_subscription_jobs', 'meta_whatsapp_subscription_jobs', 'meta_page_subscription_jobs',
                        'presupuestos', 'reportes_inversion_general', 'reportes_inversion_cliente', 'reportes_google_ads', 'reportes_meta_ads', 'gestion_publicitaria',
                    ])
                    ->pluck('id')->all());
            } else {
                $role->permissions()->sync(Permission::query()
                    ->whereIn('name', collect($defaults)->map(fn ($name) => PermissionCatalog::PREFIX.'.'.$name))
                    ->pluck('id')->all());
            }
        }

        // Grant the requested permanent administrator role to each matching account that exists.
        // Sebastian is required; Edwin is an optional second bootstrap account in environments
        // where that user has not been created yet.
        foreach ($bootstrapUsers as $user) {
            $user->roles()->syncWithoutDetaching([Role::query()->where('slug', 'super_administrador')->value('id')]);
            $user->permissions()->sync(Permission::query()->pluck('id')->all());
            $user->forceFill(['estado_suscripcion' => true])->save();
        }
    }
}
