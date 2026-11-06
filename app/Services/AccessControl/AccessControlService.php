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

        return DB::transaction(function () use ($data, $target, $role, $permissionIds, $customerIds): User {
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
                $id => ['is_role_default' => $rolePermissionIds->contains($id)],
            ]);
            $user->permissions()->sync($permissionAssignments->all());

            // A missing role grant is an explicit per-user denial until that role grant is removed.
            DB::table('permission_user_denials')->where('user_id', $user->id)->delete();
            $deniedPermissionIds = $rolePermissionIds->diff($permissionIds);
            if ($deniedPermissionIds->isNotEmpty()) {
                DB::table('permission_user_denials')->insert(
                    $deniedPermissionIds->map(fn (int $id) => [
                        'user_id' => $user->id,
                        'permission_id' => $id,
                    ])->all()
                );
            }
            $user->customers()->sync($customerIds->all());

            return $user->fresh(['roles', 'permissions', 'customers']);
        });
    }

    /**
     * Propagate role additions and removals while preserving user grants and explicit denials.
     *
     * New role permissions are inherited unless the user has explicitly denied that permission.
     * Removed role permissions are detached only when they were inherited from this role.
     */
    public function syncRolePermissionAssignments(Role $role, iterable $previousPermissionIds, iterable $permissionIds): void
    {
        $previous = collect($previousPermissionIds)->map(fn ($id) => (int) $id)->unique();
        $current = collect($permissionIds)->map(fn ($id) => (int) $id)->unique();
        $added = $current->diff($previous);
        $removed = $previous->diff($current);
        $userIds = $role->users()->pluck('users.id');

        if ($userIds->isEmpty()) {
            return;
        }

        if ($removed->isNotEmpty()) {
            DB::table('permission_user')
                ->whereIn('user_id', $userIds)
                ->whereIn('permission_id', $removed)
                ->where('is_role_default', true)
                ->delete();

            // A denial only applies while the permission is part of the role.
            DB::table('permission_user_denials')
                ->whereIn('user_id', $userIds)
                ->whereIn('permission_id', $removed)
                ->delete();
        }

        foreach ($userIds as $userId) {
            foreach ($added as $permissionId) {
                $isDenied = DB::table('permission_user_denials')
                    ->where('user_id', $userId)
                    ->where('permission_id', $permissionId)
                    ->exists();
                $alreadyAssigned = DB::table('permission_user')
                    ->where('user_id', $userId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $isDenied && ! $alreadyAssigned) {
                    DB::table('permission_user')->insert([
                        'user_id' => $userId,
                        'permission_id' => $permissionId,
                        'is_role_default' => true,
                    ]);
                }
            }
        }
    }

    public function deleteUser(User $target, User $actor): void
    {
        $this->assertCanManageTarget($actor, $target);
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['user' => 'No puedes eliminar tu propia cuenta.']);
        }
        DB::transaction(function () use ($target): void {
            if ($target->isSuperAdmin()) {
                $this->lockSuperAdminAssignments();
                $this->assertNotLastSuperAdmin($target);
            }
            $target->delete();
        });
    }

    public function setSubscription(User $target, bool $active, User $actor): void
    {
        $this->assertCanManageTarget($actor, $target);
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['user' => 'No puedes cambiar tu propia suscripción.']);
        }
        DB::transaction(function () use ($target, $active): void {
            if ($target->isSuperAdmin() && ! $active) {
                $this->lockSuperAdminAssignments();
                $this->assertNotLastSuperAdmin($target);
            }
            $target->forceFill(['estado_suscripcion' => $active])->save();
            if (! $active) {
                $this->revokeSessions($target);
            }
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
