<?php

namespace App\Livewire\Admin;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl\AccessControlService;
use App\Services\AccessControl\PermissionCatalog;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class AccessControlManager extends Component
{
    #[Locked]
    public string $section = 'usuarios';
    public string $search = '';
    public ?int $editingUserId = null;
    public ?int $editingRoleId = null;
    public ?int $editingPermissionId = null;
    public string $name = '';
    public string $email = '';
    public ?int $roleId = null;
    public array $permissionIds = [];
    public array $customerIds = [];
    public bool $subscriptionActive = true;
    public string $roleName = '';
    public string $roleSlug = '';
    public string $roleDescription = '';
    public array $rolePermissionIds = [];
    public string $permissionName = '';
    public string $permissionModule = 'leadsya';
    public string $permissionResource = '';
    public string $permissionAction = '';
    public string $permissionDescription = '';
    public string $notice = '';

    public function mount(string $section = 'usuarios'): void
    {
        abort_unless(in_array($section, ['usuarios', 'roles', 'permisos'], true), 404);
        $this->section = $section;
        $this->authorizeSection('ver');
    }

    public function render()
    {
        $data = match ($this->section) {
            'usuarios' => [
                'users' => User::query()->with(['roles', 'customers'])
                    ->when(! auth()->user()->isSuperAdmin(), fn ($query) => $query
                        ->whereDoesntHave('roles', fn ($roles) => $roles->where('is_super_admin', true))
                        ->whereHas('customers', fn ($customers) => $customers->whereIn('customers.id', auth()->user()->accessibleCustomerIds()))
                        ->whereDoesntHave('customers', fn ($customers) => $customers->whereNotIn('customers.id', auth()->user()->accessibleCustomerIds())))
                    ->when($this->search !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', '%'.$this->search.'%')->orWhere('email', 'like', '%'.$this->search.'%')))->orderBy('name')->paginate(15),
                'roles' => Role::query()->orderBy('name')->get(),
                'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
                'permissions' => Permission::query()->orderBy('resource')->orderBy('action')->get(),
            ],
            'roles' => ['roles' => Role::query()->withCount('users')->with('permissions')->orderBy('name')->get(), 'permissions' => Permission::query()->orderBy('resource')->orderBy('action')->get()],
            default => ['permissions' => Permission::query()->orderBy('resource')->orderBy('action')->when($this->search !== '', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))->paginate(30)],
        };

        return view('livewire.admin.access-control-manager', $data);
    }

    public function newUser(): void
    {
        $this->authorizeAction('usuarios', 'crear');
        $this->resetUserForm();
        $this->roleId = Role::query()->where('slug', 'trafficker')->value('id');
        $this->applyRoleDefaults();
    }

    public function editUser(int $id): void
    {
        $this->authorizeAction('usuarios', 'actualizar');
        $user = User::query()->with(['roles', 'permissions', 'customers'])->findOrFail($id);
        app(AccessControlService::class)->assertCanManageTarget(auth()->user(), $user);
        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->roleId = $user->roles->first()?->id;
        $this->permissionIds = $user->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->customerIds = $user->customers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->subscriptionActive = (bool) $user->estado_suscripcion;
    }

    public function applyRoleDefaults(): void
    {
        $role = Role::query()->with('permissions')->find($this->roleId);
        if (! $role) {
            $this->permissionIds = [];
            return;
        }
        if ($role->is_super_admin && ! auth()->user()->isSuperAdmin()) {
            $this->addError('roleId', 'Solo un Superadministrador puede asignar este rol.');
            $this->roleId = null;
            return;
        }
        $this->permissionIds = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! auth()->user()->isSuperAdmin()) {
            $allowed = auth()->user()->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id)->all();
            $this->permissionIds = array_values(array_intersect($this->permissionIds, $allowed));
        }
    }

    public function saveUser(): void
    {
        $this->authorizeAction('usuarios', $this->editingUserId ? 'actualizar' : 'crear');
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingUserId)],
            'roleId' => ['required', 'integer', 'exists:roles,id'],
            'permissionIds' => ['array'], 'permissionIds.*' => ['integer', 'exists:permissions,id'],
            'customerIds' => ['array'], 'customerIds.*' => ['integer', 'exists:customers,id'],
            'subscriptionActive' => ['boolean'],
        ]);
        $user = app(AccessControlService::class)->saveUser([
            'name' => $this->name, 'email' => $this->email, 'role_id' => $this->roleId,
            'permission_ids' => $this->permissionIds, 'customer_ids' => $this->customerIds,
            'estado_suscripcion' => $this->subscriptionActive,
        ], $this->editingUserId ? User::query()->findOrFail($this->editingUserId) : null, auth()->user());

        if (! $this->editingUserId) {
            Password::sendResetLink(['email' => $user->email]);
        }
        $this->notice = $this->editingUserId ? 'Usuario actualizado.' : 'Usuario creado. Se solicitó el envío del enlace para definir contraseña.';
        $this->resetUserForm();
    }

    public function deleteUser(int $id): void
    {
        $this->authorizeAction('usuarios', 'eliminar');
        app(AccessControlService::class)->deleteUser(User::query()->findOrFail($id), auth()->user());
        $this->notice = 'Usuario eliminado.';
    }

    public function toggleSubscription(int $id): void
    {
        $this->authorizeAction('usuarios', 'cambiar_suscripcion');
        $user = User::query()->findOrFail($id);
        app(AccessControlService::class)->assertCanManageTarget(auth()->user(), $user);
        app(AccessControlService::class)->setSubscription($user, ! $user->estado_suscripcion, auth()->user());
        $this->notice = 'Suscripción actualizada. Las sesiones activas fueron revocadas al desactivar la cuenta.';
    }

    public function sendPasswordReset(int $id): void
    {
        $this->authorizeAction('usuarios', 'restablecer_contrasena');
        $user = User::query()->findOrFail($id);
        app(AccessControlService::class)->assertCanManageTarget(auth()->user(), $user);
        Password::sendResetLink(['email' => $user->email]);
        $this->notice = 'Se solicitó el envío del enlace para restablecer la contraseña.';
    }

    public function newRole(): void
    {
        $this->authorizeAction('roles', 'crear');
        $this->resetRoleForm();
    }

    public function newPermission(): void
    {
        $this->authorizeAction('permisos', 'crear');
        $this->resetPermissionForm();
    }

    public function editRole(int $id): void
    {
        $this->authorizeAction('roles', 'actualizar');
        $role = Role::query()->with('permissions')->findOrFail($id);
        if ($role->is_super_admin && ! auth()->user()->isSuperAdmin()) {
            abort(403);
        }
        $this->editingRoleId = $role->id;
        $this->roleName = $role->name;
        $this->roleSlug = $role->slug;
        $this->roleDescription = $role->description ?? '';
        $this->rolePermissionIds = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function saveRole(): void
    {
        $this->authorizeAction('roles', $this->editingRoleId ? 'actualizar' : 'crear');
        $this->validate([
            'roleName' => ['required', 'string', 'max:100'],
            'roleSlug' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('roles', 'slug')->ignore($this->editingRoleId)],
            'roleDescription' => ['nullable', 'string', 'max:2000'],
            'rolePermissionIds' => ['array'], 'rolePermissionIds.*' => ['integer', 'exists:permissions,id'],
        ]);
        $ids = collect($this->rolePermissionIds)->map(fn ($id) => (int) $id)->unique();
        if (! auth()->user()->isSuperAdmin()) {
            $own = auth()->user()->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id);
            if ($ids->diff($own)->isNotEmpty()) {
                throw ValidationException::withMessages(['rolePermissionIds' => 'No puedes definir permisos que no tienes.']);
            }
        }
        $role = $this->editingRoleId ? Role::query()->findOrFail($this->editingRoleId) : new Role();
        if ($role->is_super_admin && ! auth()->user()->isSuperAdmin()) {
            abort(403);
        }
        $previousPermissionIds = $role->exists
            ? $role->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id)
            : collect();
        \Illuminate\Support\Facades\DB::transaction(function () use ($role, $ids, $previousPermissionIds): void {
            $role->fill(['name' => $this->roleName, 'slug' => Str::slug($this->roleSlug, '_'), 'description' => $this->roleDescription])->save();
            $role->permissions()->sync($ids->all());
            app(AccessControlService::class)->syncRolePermissionAssignments($role, $previousPermissionIds, $ids);
        });
        $this->notice = 'Rol guardado. Los permisos heredados se actualizaron para sus usuarios; los permisos y excepciones individuales se conservaron.';
        $this->resetRoleForm();
    }

    public function deleteRole(int $id): void
    {
        $this->authorizeAction('roles', 'eliminar');
        $role = Role::query()->findOrFail($id);
        if ($role->is_system || $role->is_super_admin || $role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'No se pueden eliminar roles del sistema o roles que tengan usuarios.']);
        }
        $role->delete();
        $this->notice = 'Rol eliminado.';
    }

    public function editPermission(int $id): void
    {
        $this->authorizeAction('permisos', 'actualizar');
        $permission = Permission::query()->findOrFail($id);
        $this->editingPermissionId = $permission->id;
        $this->permissionName = $permission->name;
        $this->permissionModule = $permission->module;
        $this->permissionResource = $permission->resource;
        $this->permissionAction = $permission->action;
        $this->permissionDescription = $permission->description ?? '';
    }

    public function savePermission(): void
    {
        $this->authorizeAction('permisos', $this->editingPermissionId ? 'actualizar' : 'crear');
        $this->validate([
            'permissionModule' => ['required', 'string', Rule::in(['leadsya'])],
            'permissionResource' => ['required', 'string', 'max:100', 'alpha_dash'],
            'permissionAction' => ['required', 'string', 'max:100', 'alpha_dash'],
            'permissionDescription' => ['nullable', 'string', 'max:255'],
        ]);
        $name = Str::lower($this->permissionModule.'.'.$this->permissionResource.'.'.$this->permissionAction);
        $duplicate = Permission::query()->where('name', $name)->when($this->editingPermissionId, fn ($q) => $q->whereKeyNot($this->editingPermissionId))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['permissionAction' => 'Ya existe este permiso.']);
        }
        if (! auth()->user()->isSuperAdmin() && $this->editingPermissionId) {
            $old = Permission::query()->findOrFail($this->editingPermissionId);
            if ($old->users()->whereKey(auth()->id())->exists()) {
                throw ValidationException::withMessages(['permissionAction' => 'No puedes cambiar la clave de un permiso que tienes asignado.']);
            }
        }
        $permission = $this->editingPermissionId ? Permission::query()->findOrFail($this->editingPermissionId) : new Permission();
        $permission->fill(['name' => $name, 'module' => Str::lower($this->permissionModule), 'resource' => Str::lower($this->permissionResource), 'action' => Str::lower($this->permissionAction), 'description' => $this->permissionDescription])->save();
        $this->notice = 'Permiso guardado.';
        $this->resetPermissionForm();
    }

    public function deletePermission(int $id): void
    {
        $this->authorizeAction('permisos', 'eliminar');
        $permission = Permission::query()->findOrFail($id);
        if ($permission->users()->exists() || $permission->roles()->exists()) {
            throw ValidationException::withMessages(['permission' => 'Retira primero este permiso de usuarios y roles.']);
        }
        $permission->delete();
        $this->notice = 'Permiso eliminado.';
    }

    private function authorizeSection(string $action): void
    {
        $this->authorizeAction($this->section, $action);
    }

    private function authorizeAction(string $resource, string $action): void
    {
        abort_unless(auth()->user()?->hasPermission(PermissionCatalog::PREFIX.'.'.$resource.'.'.$action), 403);
    }

    private function resetUserForm(): void
    {
        $this->reset('editingUserId', 'name', 'email', 'roleId', 'permissionIds', 'customerIds', 'subscriptionActive');
        $this->subscriptionActive = true;
    }

    private function resetRoleForm(): void
    {
        $this->reset('editingRoleId', 'roleName', 'roleSlug', 'roleDescription', 'rolePermissionIds');
    }

    private function resetPermissionForm(): void
    {
        $this->reset('editingPermissionId', 'permissionName', 'permissionResource', 'permissionAction', 'permissionDescription');
        $this->permissionModule = 'leadsya';
    }
}
