<div class="p-6 space-y-6 text-white">
    @php
        $actor = auth()->user();
        $canCreate = $actor?->hasPermission('leadsya.'.$section.'.crear') ?? false;
        $canUpdate = $actor?->hasPermission('leadsya.'.$section.'.actualizar') ?? false;
        $canDelete = $actor?->hasPermission('leadsya.'.$section.'.eliminar') ?? false;
    @endphp
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-[.2em] text-white/60">Configuraciones · Usuarios</p>
            <h1 class="mt-2 text-2xl font-semibold">{{ ucfirst($section) }}</h1>
            <p class="mt-1 text-sm text-white/70">Controla accesos por usuario, permisos y clientes asociados.</p>
        </div>
        <nav class="flex flex-wrap gap-2" aria-label="Configuración de acceso">
            @foreach (['usuarios' => 'Usuarios', 'roles' => 'Roles', 'permisos' => 'Permisos'] as $key => $label)
                <a href="{{ route('configuracion.'.$key.'.index') }}" wire:navigate
                    class="rounded-lg px-3 py-2 text-sm {{ $section === $key ? 'bg-white text-slate-900' : 'bg-white/10 text-white hover:bg-white/20' }}">{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if ($notice !== '')
        <div class="rounded-xl border border-emerald-300/30 bg-emerald-400/10 p-3 text-sm text-emerald-100" role="status">{{ $notice }}</div>
    @endif
    @error('user') <div class="rounded-xl bg-red-400/10 p-3 text-sm text-red-100">{{ $message }}</div> @enderror
    @error('role') <div class="rounded-xl bg-red-400/10 p-3 text-sm text-red-100">{{ $message }}</div> @enderror
    @error('permission') <div class="rounded-xl bg-red-400/10 p-3 text-sm text-red-100">{{ $message }}</div> @enderror

    @if ($section === 'usuarios')
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(340px,.8fr)]">
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-4">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <input wire:model.live.debounce.300ms="search" type="search" placeholder="Buscar usuario…" class="w-full max-w-sm rounded-lg border-white/15 bg-white/10 text-white placeholder:text-white/45 focus:border-teal-300 focus:ring-teal-300">
                    @if($canCreate)<button wire:click="newUser" type="button" class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-teal-400">Crear usuario</button>@endif
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[780px] text-left text-sm">
                        <thead class="border-b border-white/10 text-xs uppercase text-white/55"><tr><th class="px-3 py-3">Usuario</th><th class="px-3 py-3">Rol</th><th class="px-3 py-3">Clientes</th><th class="px-3 py-3">Estados</th><th class="px-3 py-3">Acciones</th></tr></thead>
                        <tbody class="divide-y divide-white/10">
                            @foreach ($users as $user)
                                <tr>
                                    <td class="px-3 py-3"><div class="font-medium">{{ $user->name }}</div><div class="text-xs text-white/55">{{ $user->email }}</div></td>
                                    <td class="px-3 py-3">{{ $user->roles->first()?->name ?? 'Sin rol' }}</td>
                                    <td class="px-3 py-3">{{ $user->customers->pluck('name')->join(', ') ?: 'Sin asignar' }}</td>
                                    <td class="px-3 py-3"><div>{{ $user->estado_logueo === 'activo' ? 'Acceso activo' : 'Bloqueado' }}</div><div class="text-xs {{ $user->estado_suscripcion ? 'text-emerald-200' : 'text-amber-200' }}">Suscripción {{ $user->estado_suscripcion ? 'activa' : 'inactiva' }}</div></td>
                                    <td class="px-3 py-3"><div class="flex flex-wrap gap-2">
                                        @if($canUpdate)<button wire:click="editUser({{ $user->id }})" class="text-teal-200 hover:text-white">Editar</button>@endif
                                        @if($actor?->hasPermission('leadsya.usuarios.restablecer_contrasena'))<button wire:click="sendPasswordReset({{ $user->id }})" class="text-white/70 hover:text-white">Restablecer contraseña</button>@endif
                                        @if (! $user->is(auth()->user()))
                                            @if($actor?->hasPermission('leadsya.usuarios.cambiar_suscripcion'))<button wire:click="toggleSubscription({{ $user->id }})" class="text-amber-200 hover:text-white">{{ $user->estado_suscripcion ? 'Desactivar' : 'Activar' }}</button>@endif
                                            @if($canDelete)<button wire:click="deleteUser({{ $user->id }})" wire:confirm="¿Eliminar este usuario?" class="text-red-200 hover:text-white">Eliminar</button>@endif
                                        @endif
                                    </div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $users->links() }}</div>
            </section>

            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-5">
                <h2 class="text-lg font-semibold">{{ $editingUserId ? 'Modificar usuario' : 'Crear usuario' }}</h2>
                <p class="mt-1 text-xs text-white/55">Al elegir el rol, sus permisos aparecen preseleccionados y puedes ajustarlos para este usuario. Los cambios futuros del rol se sincronizan con sus usuarios, conservando sus excepciones individuales.</p>
                <form wire:submit="saveUser" class="mt-5 space-y-4">
                    <label class="block text-sm">Nombre<input wire:model="name" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                    @error('name') <p class="text-xs text-red-200">{{ $message }}</p> @enderror
                    <label class="block text-sm">Correo<input wire:model="email" type="email" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                    @error('email') <p class="text-xs text-red-200">{{ $message }}</p> @enderror
                    <label class="block text-sm">Rol<select wire:model="roleId" wire:change="applyRoleDefaults" class="mt-1 w-full rounded-lg border-white/15 bg-slate-900 text-white"><option value="">Selecciona…</option>@foreach ($roles as $role) @if (! $role->is_super_admin || auth()->user()->isSuperAdmin())<option value="{{ $role->id }}">{{ $role->name }}</option>@endif @endforeach</select></label>
                    @error('roleId') <p class="text-xs text-red-200">{{ $message }}</p> @enderror
                    <fieldset><legend class="mb-2 text-sm font-medium">Clientes asociados</legend><div class="max-h-36 space-y-2 overflow-auto rounded-lg border border-white/10 p-3">@forelse ($customers as $customer)<label class="flex items-center gap-2 text-sm text-white/85"><input wire:model="customerIds" type="checkbox" value="{{ $customer->id }}" class="rounded border-white/30 bg-white/10 text-teal-400">{{ $customer->name }}</label>@empty<p class="text-xs text-white/50">No hay clientes disponibles en tu alcance.</p>@endforelse</div></fieldset>
                    @error('customerIds') <p class="text-xs text-red-200">{{ $message }}</p> @enderror
                    <fieldset><legend class="mb-2 text-sm font-medium">Permisos del usuario</legend><p class="mb-2 text-xs text-white/55">Puedes seleccionar permisos independientemente del rol. Al cambiar el rol, se precargan sus permisos configurados.</p><div class="max-h-72 space-y-3 overflow-auto rounded-lg border border-white/10 p-3">
                        @foreach ($permissions->groupBy('resource') as $resource => $items)
                            <div><h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-teal-200">{{ str_replace('_', ' ', $resource) }}</h3><div class="grid grid-cols-2 gap-x-3 gap-y-1">@foreach ($items as $permission)<label class="flex items-center gap-2 text-xs text-white/80"><input wire:model="permissionIds" type="checkbox" value="{{ $permission->id }}" class="rounded border-white/30 bg-white/10 text-teal-400">{{ $permission->action }}</label>@endforeach</div></div>
                        @endforeach
                    </div></fieldset>
                    @error('permissionIds') <p class="text-xs text-red-200">{{ $message }}</p> @enderror
                    <label class="flex items-center gap-3 rounded-lg bg-white/5 p-3 text-sm"><input wire:model="subscriptionActive" type="checkbox" class="rounded border-white/30 bg-white/10 text-teal-400">Suscripción activa</label>
                    <div class="flex gap-2"><button class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Guardar</button><button wire:click="newUser" type="button" class="rounded-lg bg-white/10 px-4 py-2 text-sm">Limpiar</button></div>
                </form>
            </section>
        </div>
    @elseif ($section === 'roles')
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(320px,.65fr)]">
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-4"><div class="mb-4 flex justify-between"><h2 class="font-semibold">Roles configurados</h2>@if($canCreate)<button wire:click="newRole" class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Crear rol</button>@endif</div>
                <div class="space-y-3">@foreach ($roles as $role)<article class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-white/10 p-4"><div><div class="font-medium">{{ $role->name }} @if ($role->is_super_admin)<span class="ml-2 rounded bg-purple-400/20 px-2 py-1 text-xs text-purple-100">Protegido</span>@endif</div><p class="text-xs text-white/55">{{ $role->slug }} · {{ $role->users_count }} usuarios · {{ $role->permissions->count() }} permisos iniciales</p><p class="mt-1 text-sm text-white/70">{{ $role->description }}</p></div><div class="flex gap-3">@if($canUpdate)<button wire:click="editRole({{ $role->id }})" class="text-teal-200">Editar</button>@endif @if($canDelete && ! $role->is_system)<button wire:click="deleteRole({{ $role->id }})" wire:confirm="¿Eliminar este rol?" class="text-red-200">Eliminar</button>@endif</div></article>@endforeach</div>
            </section>
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-5"><h2 class="text-lg font-semibold">{{ $editingRoleId ? 'Modificar rol' : 'Crear rol' }}</h2><form wire:submit="saveRole" class="mt-4 space-y-4">
                <label class="block text-sm">Nombre<input wire:model="roleName" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Identificador<input wire:model="roleSlug" placeholder="ej. analista" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Descripción<textarea wire:model="roleDescription" rows="2" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></textarea></label>
                <fieldset><legend class="mb-2 text-sm">Permisos iniciales</legend><p class="mb-2 text-xs text-white/60">Estos permisos se preseleccionan al asignar el rol y luego se pueden ajustar en cada usuario.</p><div class="max-h-96 space-y-3 overflow-auto rounded-lg border border-white/10 p-3">@foreach ($permissions->groupBy('resource') as $resource => $items)<div><h3 class="text-xs uppercase text-teal-200">{{ str_replace('_', ' ', $resource) }}</h3><div class="grid grid-cols-2 gap-1">@foreach ($items as $permission)<label class="flex items-center gap-2 text-xs"><input wire:model="rolePermissionIds" type="checkbox" value="{{ $permission->id }}" class="rounded border-white/30 bg-white/10 text-teal-400">{{ $permission->action }}</label>@endforeach</div></div>@endforeach</div></fieldset>
                <button class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Guardar rol</button>
            </form></section>
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(320px,.7fr)]">
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-4"><div class="mb-4 flex flex-wrap justify-between gap-3"><input wire:model.live.debounce.300ms="search" placeholder="Buscar permiso…" class="w-full max-w-sm rounded-lg border-white/15 bg-white/10 text-white placeholder:text-white/45">@if($canCreate)<button wire:click="newPermission" class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Nuevo permiso</button>@endif</div>
                <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-left text-sm"><thead class="border-b border-white/10 text-xs uppercase text-white/55"><tr><th class="px-3 py-3">Permiso</th><th class="px-3 py-3">Recurso</th><th class="px-3 py-3">Descripción</th><th class="px-3 py-3">Acciones</th></tr></thead><tbody class="divide-y divide-white/10">@foreach ($permissions as $permission)<tr><td class="px-3 py-3 font-mono text-xs">{{ $permission->name }}</td><td class="px-3 py-3">{{ $permission->resource }}.{{ $permission->action }}</td><td class="px-3 py-3 text-white/65">{{ $permission->description }}</td><td class="px-3 py-3">@if($canUpdate)<button wire:click="editPermission({{ $permission->id }})" class="text-teal-200">Editar</button>@endif @if($canDelete)<button wire:click="deletePermission({{ $permission->id }})" wire:confirm="¿Eliminar permiso?" class="ml-2 text-red-200">Eliminar</button>@endif</td></tr>@endforeach</tbody></table></div><div class="mt-4">{{ $permissions->links() }}</div>
            </section>
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-5"><h2 class="text-lg font-semibold">{{ $editingPermissionId ? 'Modificar permiso' : 'Crear permiso' }}</h2><p class="mt-1 text-xs text-white/55">Clave generada con el formato módulo.recurso.acción.</p><form wire:submit="savePermission" class="mt-4 space-y-4">
                <label class="block text-sm">Aplicación<input wire:model="permissionModule" readonly class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white/60"></label>
                <label class="block text-sm">Recurso<input wire:model="permissionResource" placeholder="leads" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Acción<input wire:model="permissionAction" placeholder="ver" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Descripción<input wire:model="permissionDescription" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <p class="rounded-lg bg-black/20 p-3 font-mono text-xs text-teal-100">{{ strtolower($permissionModule.'.'.$permissionResource.'.'.$permissionAction) }}</p>
                <button class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Guardar permiso</button>
            </form></section>
        </div>
    @endif
</div>
