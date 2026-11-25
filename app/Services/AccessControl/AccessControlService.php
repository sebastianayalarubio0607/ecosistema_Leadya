<?php

namespace App\Services\AccessControl;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccessControlService
{
    /** Save account, role, permission choices, and customer scope atomically. */
    public function saveUser(array $data, ?User $target, User $actor): User
    {
        $role = Role::query()->findOrFail($data['role_id']);
        $this->assertCanManageTarget($actor, $target, $role);
        $permissionIds = collect($data['permission_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
        $allowed = null;
        if (! $actor->isSuperAdmin()) {
            $allowed = $actor->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id);
            if ($permissionIds->diff($allowed)->isNotEmpty()) {
                throw ValidationException::withMessages(['permission_ids' => 'No puedes asignar permisos que no tienes.']);
            }
            if ($role->is_super_admin) {
                throw ValidationException::withMessages(['role_id' => 'Solo un Superadministrador puede asignar este rol.']);
            }
        }
        if ($target?->is($actor) && $target->estado_suscripcion && ! (bool) ($data['estado_suscripcion'] ?? true)) {
            throw ValidationException::withMessages(['estado_suscripcion' => 'No puedes desactivar tu propia suscripción.']);
        }
        $customerIds = collect($data['customer_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
        if (! $role->is_super_admin && $customerIds->isEmpty()) {
            throw ValidationException::withMessages(['customer_ids' => 'Asigna al menos un cliente al usuario.']);
        }
        if (! $actor->isSuperAdmin()) {
            $allowedCustomers = collect($actor->accessibleCustomerIds());
            if ($customerIds->diff($allowedCustomers)->isNotEmpty()) {
                throw ValidationException::withMessages(['customer_ids' => 'Solo puedes asignar clientes que ya están asociados a tu cuenta.']);
            }
        }

        return DB::transaction(function () use ($data, $target, $role, $permissionIds, $customerIds, $actor): User {
            $wasSubscriptionActive = $target?->estado_suscripcion;
            if ($target?->isSuperAdmin() && (! $role->is_super_admin || ! (bool) ($data['estado_suscripcion'] ?? true))) {
                $this->lockSuperAdminAssignments();
                $this->assertNotLastSuperAdmin($target);
            }
            $user = $target ?? new User();
            $user->fill([
                'name' => trim($data['name']),
                'email' => Str::lower(trim($data['email'])),
                'estado_suscripcion' => (bool) ($data['estado_suscripcion'] ?? true),
            ]);
            if (! $target) {
                $user->password = Str::random(64);
                $user->estado_logueo = 'activo';
                $user->failed_login_attempts = 0;
            }
            $user->save();
            if ($target && $wasSubscriptionActive && ! $user->estado_suscripcion) {
                $this->revokeSessions($user);
            }
            $user->roles()->sync([$role->id]);
            $rolePermissionIds = $role->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id);
            $permissionAssignments = $permissionIds->mapWithKeys(fn (int $id) => [
                // Record the template source only at creation; afterward all grants are user-owned.
                $id => ['is_role_default' => ! $target && $rolePermissionIds->contains($id)],
            ]);
            $user->permissions()->sync($permissionAssignments->all());
            $user->customers()->sync($customerIds->all());

            app(UserActivityLogger::class)->record(
                $actor,
                $target ? 'actualizar' : 'crear',
                $user,
                ['name', 'email', 'role', 'permissions', 'customers', 'estado_suscripcion']
            );

            return $user->fresh(['roles', 'permissions', 'customers']);
        });
    }

    public function deleteUser(User $target, User $actor): void
    {
        $this->assertCanManageTarget($actor, $target);
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['user' => 'No puedes eliminar tu propia cuenta.']);
        }
        DB::transaction(function () use ($target, $actor): void {
            if ($target->isSuperAdmin()) {
                $this->lockSuperAdminAssignments();
                $this->assertNotLastSuperAdmin($target);
            }
            app(UserActivityLogger::class)->record($actor, 'eliminar', $target, ['name', 'email']);
            $target->delete();
        });
    }

    public function setSubscription(User $target, bool $active, User $actor): void
    {
        $this->assertCanManageTarget($actor, $target);
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['user' => 'No puedes cambiar tu propia suscripción.']);
        }
        DB::transaction(function () use ($target, $active, $actor): void {
            if ($target->isSuperAdmin() && ! $active) {
                $this->lockSuperAdminAssignments();
                $this->assertNotLastSuperAdmin($target);
            }
            $target->forceFill(['estado_suscripcion' => $active])->save();
            app(UserActivityLogger::class)->record($actor, 'actualizar', $target, ['estado_suscripcion']);
            if (! $active) {
                $this->revokeSessions($target);
            }
        });
    }

    /** Apply selected permissions to a manageable group of users as one atomic operation. */
    public function applyPermissionsInBulk(array $userIds, array $permissionIds, string $action, User $actor): int
    {
        if (! in_array($action, ['add', 'remove'], true)) {
            throw ValidationException::withMessages(['bulkAction' => 'Selecciona si deseas agregar o retirar permisos.']);
        }

        $permissionIds = collect($permissionIds)->map(fn ($id) => (int) $id)->unique()->values();
        if (! $actor->isSuperAdmin()) {
            $allowed = $actor->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id);
            if ($permissionIds->diff($allowed)->isNotEmpty()) {
                throw ValidationException::withMessages(['bulkPermissionIds' => 'No puedes asignar permisos que no tienes.']);
            }
        }

        return DB::transaction(function () use ($userIds, $permissionIds, $action, $actor): int {
            $users = User::query()->whereIn('id', $userIds)->get();
            if ($users->count() !== count(array_unique($userIds))) {
                throw ValidationException::withMessages(['bulkUserIds' => 'La selección contiene usuarios que ya no existen.']);
            }

            foreach ($users as $user) {
                $this->assertCanManageTarget($actor, $user);

                if ($action === 'add') {
                    foreach ($permissionIds as $permissionId) {
                        DB::table('permission_user')->updateOrInsert(
                            ['user_id' => $user->id, 'permission_id' => $permissionId],
                            ['is_role_default' => false]
                        );
                    }
                } else {
                    $user->permissions()->detach($permissionIds->all());
                }

                app(UserActivityLogger::class)->record($actor, 'actualizar', $user, ['permissions']);
            }

            return $users->count();
        });
    }

    /** Add or remove selected clients from a manageable group without replacing other assignments. */
    public function applyCustomersInBulk(array $userIds, array $customerIds, string $action, User $actor): int
    {
        if (! in_array($action, ['add', 'remove'], true)) {
            throw ValidationException::withMessages(['bulkCustomerAction' => 'Selecciona si deseas agregar o retirar clientes.']);
        }

        $userIds = collect($userIds)->map(fn ($id) => (int) $id)->unique()->values();
        $customerIds = collect($customerIds)->map(fn ($id) => (int) $id)->unique()->values();

        if (! $actor->isSuperAdmin()) {
            $allowedCustomerIds = collect($actor->accessibleCustomerIds());
            if ($customerIds->diff($allowedCustomerIds)->isNotEmpty()) {
                throw ValidationException::withMessages(['bulkCustomerIds' => 'Solo puedes asignar clientes asociados a tu cuenta.']);
            }
        }

        return DB::transaction(function () use ($userIds, $customerIds, $action, $actor): int {
            $users = User::query()->whereIn('id', $userIds)->with('roles')->lockForUpdate()->get();
            if ($users->count() !== $userIds->count()) {
                throw ValidationException::withMessages(['bulkUserIds' => 'La selección contiene usuarios que ya no existen.']);
            }

            $affected = 0;
            foreach ($users as $user) {
                $this->assertCanManageTarget($actor, $user);

                $currentCustomerIds = DB::table('customer_user')
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->pluck('customer_id')
                    ->map(fn ($id) => (int) $id);
                $nextCustomerIds = $action === 'add'
                    ? $currentCustomerIds->merge($customerIds)->unique()->values()
                    : $currentCustomerIds->diff($customerIds)->values();

                if (! $user->isSuperAdmin() && $nextCustomerIds->isEmpty()) {
                    throw ValidationException::withMessages([
                        'bulkCustomerIds' => "La operación dejaría a {$user->name} sin clientes asociados.",
                    ]);
                }

                if ($currentCustomerIds->sort()->values()->all() === $nextCustomerIds->sort()->values()->all()) {
                    continue;
                }

                $user->customers()->sync($nextCustomerIds->all());
                app(UserActivityLogger::class)->record($actor, 'actualizar', $user, ['customers']);
                $affected++;
            }

            return $affected;
        });
    }

    public function assertCanManageTarget(User $actor, ?User $target, ?Role $newRole = null): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }
        if ($target?->isSuperAdmin() || $newRole?->is_super_admin) {
            throw ValidationException::withMessages(['role_id' => 'Solo un Superadministrador puede gestionar cuentas Superadministradoras.']);
        }
        if ($target && ! $target->is($actor)) {
            $actorCustomers = collect($actor->accessibleCustomerIds());
            $targetCustomers = DB::table('customer_user')->where('user_id', $target->id)->pluck('customer_id')->map(fn ($id) => (int) $id);
            if ($targetCustomers->isEmpty() || $targetCustomers->diff($actorCustomers)->isNotEmpty()) {
                throw ValidationException::withMessages(['user' => 'Solo puedes gestionar usuarios cuyos clientes estén dentro de tu propio alcance.']);
            }
        }
    }

    public function assertNotLastSuperAdmin(User $target): void
    {
        $remaining = User::query()->whereKeyNot($target->id)
            ->where('estado_logueo', 'activo')->where('estado_suscripcion', true)
            ->whereHas('roles', fn ($query) => $query->where('is_super_admin', true))->lockForUpdate()->exists();
        if (! $remaining) {
            throw ValidationException::withMessages(['user' => 'Debe permanecer al menos un Superadministrador activo.']);
        }
    }

    private function lockSuperAdminAssignments(): void
    {
        Role::query()->where('is_super_admin', true)->lockForUpdate()->first();
    }

    private function revokeSessions(User $user): void
    {
        $user->forceFill([
            'remember_token' => \Illuminate\Support\Str::random(60),
            'session_version' => (int) $user->session_version + 1,
        ])->save();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
