<div class="p-6 space-y-6 text-white">
    @php
        $actor = auth()->user();
        $canCreate = $actor?->hasPermission('leadsya.'.$section.'.crear') ?? false;
        $canUpdate = $actor?->hasPermission('leadsya.'.$section.'.actualizar') ?? false;
        $canDelete = $actor?->hasPermission('leadsya.'.$section.'.eliminar') ?? false;
        $sectionTitle = $section === 'asignacion' ? 'Asignación masiva' : ucfirst($section);
    @endphp
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-[.2em] text-white/60">Configuraciones · Usuarios</p>
            <h1 class="mt-2 text-2xl font-semibold">{{ $sectionTitle }}</h1>
            <p class="mt-1 text-sm text-white/70">Controla accesos por usuario, permisos y clientes asociados.</p>
        </div>
        <nav class="flex flex-wrap gap-2" aria-label="Configuración de acceso">
            @foreach (['usuarios' => 'Usuarios', 'roles' => 'Roles', 'permisos' => 'Permisos', 'asignacion' => 'Asignación masiva'] as $key => $label)
                @if ($key === 'asignacion' ? $actor?->hasPermission('leadsya.usuarios.actualizar') : $actor?->hasPermission('leadsya.'.$key.'.ver'))
                    @php($tabRoute = $key === 'asignacion' ? route('configuracion.usuarios.asignacion') : route('configuracion.'.$key.'.index'))
                    <a href="{{ $tabRoute }}" wire:navigate
                        class="rounded-lg px-3 py-2 text-sm {{ $section === $key ? 'bg-white text-slate-900' : 'bg-white/10 text-white hover:bg-white/20' }}">{{ $label }}</a>
                @endif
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
        <div class="grid gap-6">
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
                                    <td class="px-3 py-3"><div>{{ $user->estado_logueo === 'activo' ? 'Acceso activo' : 'Bloqueado' }}</div>@if($actor?->hasPermission('leadsya.usuarios.cambiar_suscripcion') && ! $user->is(auth()->user()))<label class="mt-2 inline-flex items-center gap-2 text-xs text-white/65"><input type="checkbox" class="peer sr-only" @checked($user->estado_suscripcion) wire:change="toggleSubscription({{ $user->id }})"><span class="relative h-5 w-9 rounded-full border border-white/15 bg-slate-900/80 transition peer-checked:bg-emerald-500/80"><span class="absolute left-0.5 top-0.5 h-3.5 w-3.5 rounded-full bg-white transition peer-checked:translate-x-4"></span></span>Suscripción</label>@else<div class="text-xs {{ $user->estado_suscripcion ? 'text-emerald-200' : 'text-amber-200' }}">Suscripción {{ $user->estado_suscripcion ? 'activa' : 'inactiva' }}</div>@endif</td>
                                    <td class="px-3 py-3"><div class="flex flex-wrap gap-2">
                                        <a href="{{ route('configuracion.usuarios.profile', $user) }}" wire:navigate class="text-white/70 hover:text-white">Perfil</a>
                                        @if($canUpdate)<button wire:click="editUser({{ $user->id }})" class="text-teal-200 hover:text-white">Editar</button>@endif
                                        @if($actor?->hasPermission('leadsya.usuarios.restablecer_contrasena'))<button wire:click="sendPasswordReset({{ $user->id }})" class="text-white/70 hover:text-white">Restablecer contraseña</button>@endif
                                        @if (! $user->is(auth()->user()))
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

            @if ($activeModal === 'user')
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm" wire:click.self="closeModal">
            <section role="dialog" aria-modal="true" class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-white/10 bg-[#17182a] p-5 shadow-2xl sm:p-6">

                <div class="mb-3 flex items-start justify-between gap-3">
                    <div><h2 class="text-lg font-semibold">{{ $editingUserId ? 'Modificar usuario' : 'Crear usuario' }}</h2><p class="mt-1 text-xs text-white/55">Al crear un usuario, los permisos del rol se precargan como plantilla.</p></div>
                    <button type="button" wire:click="closeModal" aria-label="Cerrar" class="rounded-lg bg-white/10 px-3 py-2 text-white/70 hover:bg-white/15">✕</button>
                </div>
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
                    <x-toggle-switch wire:model="subscriptionActive" label="Suscripción activa" description="Si se desactiva, se cierran las sesiones activas de este usuario." />
                    <div class="flex gap-2"><button class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Guardar</button><button wire:click="newUser" type="button" class="rounded-lg bg-white/10 px-4 py-2 text-sm">Limpiar</button></div>
                </form>
            </section>
            </div>
            @endif
        </div>
    @elseif ($section === 'roles')
        <div class="grid gap-6">
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-4"><div class="mb-4 flex justify-between"><h2 class="font-semibold">Roles configurados</h2>@if($canCreate)<button wire:click="newRole" class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Crear rol</button>@endif</div>
                <div class="space-y-3">@foreach ($roles as $role)<article class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-white/10 p-4"><div><div class="font-medium">{{ $role->name }} @if ($role->is_super_admin)<span class="ml-2 rounded bg-purple-400/20 px-2 py-1 text-xs text-purple-100">Protegido</span>@endif</div><p class="text-xs text-white/55">{{ $role->slug }} · {{ $role->users_count }} usuarios · {{ $role->permissions->count() }} permisos iniciales</p><p class="mt-1 text-sm text-white/70">{{ $role->description }}</p></div><div class="flex gap-3">@if($canUpdate)<button wire:click="editRole({{ $role->id }})" class="text-teal-200">Editar</button>@endif @if($canDelete && ! $role->is_system)<button wire:click="deleteRole({{ $role->id }})" wire:confirm="¿Eliminar este rol?" class="text-red-200">Eliminar</button>@endif</div></article>@endforeach</div>
            </section>
            @if ($activeModal === 'role')
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm" wire:click.self="closeModal">
            <section role="dialog" aria-modal="true" class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-white/10 bg-[#17182a] p-5 shadow-2xl sm:p-6">
                <div class="mb-3 flex items-start justify-between gap-3"><div><h2 class="text-lg font-semibold">{{ $editingRoleId ? 'Modificar rol' : 'Crear rol' }}</h2><p class="mt-1 text-xs text-white/55">Plantilla de permisos para usuarios nuevos.</p></div><button type="button" wire:click="closeModal" aria-label="Cerrar" class="rounded-lg bg-white/10 px-3 py-2 text-white/70 hover:bg-white/15">✕</button></div>
                <form wire:submit="saveRole" class="mt-4 space-y-4">
                <label class="block text-sm">Nombre<input wire:model="roleName" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Identificador<input wire:model="roleSlug" placeholder="ej. analista" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Descripción<textarea wire:model="roleDescription" rows="2" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></textarea></label>
                <fieldset><legend class="mb-2 text-sm">Permisos iniciales</legend><p class="mb-2 text-xs text-white/60">Estos permisos se preseleccionan al asignar el rol y luego se pueden ajustar en cada usuario.</p><div class="max-h-96 space-y-3 overflow-auto rounded-lg border border-white/10 p-3">@foreach ($permissions->groupBy('resource') as $resource => $items)<div><h3 class="text-xs uppercase text-teal-200">{{ str_replace('_', ' ', $resource) }}</h3><div class="grid grid-cols-2 gap-1">@foreach ($items as $permission)<label class="flex items-center gap-2 text-xs"><input wire:model="rolePermissionIds" type="checkbox" value="{{ $permission->id }}" class="rounded border-white/30 bg-white/10 text-teal-400">{{ $permission->action }}</label>@endforeach</div></div>@endforeach</div></fieldset>
                @error('rolePermissionIds')<p class="text-xs text-rose-200">{{ $message }}</p>@enderror
                <button class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Guardar rol</button>
                </form>
            </section>
            </div>
            @endif
        </div>
    @elseif ($section === 'permisos')
        <div class="grid gap-6">
            <section class="rounded-2xl border border-white/10 bg-slate-950/30 p-4"><div class="mb-4 flex flex-wrap justify-between gap-3"><input wire:model.live.debounce.300ms="search" placeholder="Buscar permiso…" class="w-full max-w-sm rounded-lg border-white/15 bg-white/10 text-white placeholder:text-white/45">@if($canCreate)<button wire:click="newPermission" class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Nuevo permiso</button>@endif</div>
                <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-left text-sm"><thead class="border-b border-white/10 text-xs uppercase text-white/55"><tr><th class="px-3 py-3">Permiso</th><th class="px-3 py-3">Recurso</th><th class="px-3 py-3">Descripción</th><th class="px-3 py-3">Acciones</th></tr></thead><tbody class="divide-y divide-white/10">@foreach ($permissions as $permission)<tr><td class="px-3 py-3 font-mono text-xs">{{ $permission->name }}</td><td class="px-3 py-3">{{ $permission->resource }}.{{ $permission->action }}</td><td class="px-3 py-3 text-white/65">{{ $permission->description }}</td><td class="px-3 py-3">@if($canUpdate)<button wire:click="editPermission({{ $permission->id }})" class="text-teal-200">Editar</button>@endif @if($canDelete)<button wire:click="deletePermission({{ $permission->id }})" wire:confirm="¿Eliminar permiso?" class="ml-2 text-red-200">Eliminar</button>@endif</td></tr>@endforeach</tbody></table></div><div class="mt-4">{{ $permissions->links() }}</div>
            </section>
            @if ($activeModal === 'permission')
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm" wire:click.self="closeModal">
            <section role="dialog" aria-modal="true" class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-2xl border border-white/10 bg-[#17182a] p-5 shadow-2xl sm:p-6">
                <div class="mb-3 flex items-start justify-between gap-3"><div><h2 class="text-lg font-semibold">{{ $editingPermissionId ? 'Modificar permiso' : 'Crear permiso' }}</h2><p class="mt-1 text-xs text-white/55">Clave generada con el formato módulo.recurso.acción.</p></div><button type="button" wire:click="closeModal" aria-label="Cerrar" class="rounded-lg bg-white/10 px-3 py-2 text-white/70 hover:bg-white/15">✕</button></div><form wire:submit="savePermission" class="mt-4 space-y-4">
                <label class="block text-sm">Aplicación<input wire:model="permissionModule" readonly class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white/60"></label>
                <label class="block text-sm">Recurso<input wire:model="permissionResource" placeholder="leads" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Acción<input wire:model="permissionAction" placeholder="ver" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <label class="block text-sm">Descripción<input wire:model="permissionDescription" class="mt-1 w-full rounded-lg border-white/15 bg-white/10 text-white"></label>
                <p class="rounded-lg bg-black/20 p-3 font-mono text-xs text-teal-100">{{ strtolower($permissionModule.'.'.$permissionResource.'.'.$permissionAction) }}</p>
                <button class="rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950">Guardar permiso</button>
                </form>
            </section>
            </div>
            @endif
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-[minmax(320px,.8fr)_minmax(0,1.2fr)]">
            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
                <h2 class="text-lg font-semibold">Usuarios seleccionados</h2>
                <p class="mt-1 text-xs text-white/55">Busca usuarios dentro de las cuentas que puedes administrar. Puedes seleccionar hasta 250.</p>
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Buscar por nombre o correo…" class="mt-3 w-full rounded-xl border-white/10 bg-white/5 text-white placeholder:text-white/40 focus:border-teal-300 focus:ring-teal-300">
                <div class="mt-4 max-h-[30rem] space-y-2 overflow-auto rounded-xl border border-white/10 p-3">
                    @forelse ($users as $user)
                        <label wire:key="bulk-user-{{ $user->id }}" class="flex cursor-pointer items-start gap-3 rounded-lg p-2 text-sm hover:bg-white/5">
                            <input wire:model="bulkUserIds" type="checkbox" value="{{ $user->id }}" class="mt-1 rounded border-white/30 bg-white/10 text-teal-400">
                            <span class="min-w-0"><span class="block font-medium">{{ $user->name }}</span><span class="block break-all text-xs text-white/50">{{ $user->email }}</span><span class="block text-xs text-white/45">{{ $user->roles->first()?->name ?? 'Sin rol' }} · {{ $user->customers->pluck('name')->join(', ') }}</span></span>
                        </label>
                    @empty
                        <p class="p-3 text-sm text-white/50">No hay usuarios dentro de tu alcance.</p>
                    @endforelse
                </div>
                @error('bulkUserIds')<p class="mt-2 text-xs text-rose-200">{{ $message }}</p>@enderror
                @error('bulkUserIds.*')<p class="mt-2 text-xs text-rose-200">{{ $message }}</p>@enderror
            </section>

            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
                <h2 class="text-lg font-semibold">Agregar o retirar permisos</h2>
                <p class="mt-1 text-xs text-white/55">Esta operación modifica los permisos individuales de cada usuario; no cambia las plantillas de los roles.</p>
                <form wire:submit="applyBulkPermissions" class="mt-4 space-y-4">
                    <label class="block text-sm">Operación
                        <select wire:model="bulkAction" class="mt-1 w-full rounded-xl border-white/10 bg-slate-900/70 text-white focus:border-teal-300 focus:ring-teal-300">
                            <option value="add">Agregar los permisos seleccionados</option>
                            <option value="remove">Retirar los permisos seleccionados</option>
                        </select>
                    </label>
                    @error('bulkAction')<p class="text-xs text-rose-200">{{ $message }}</p>@enderror

                    <fieldset>
                        <legend class="mb-2 text-sm font-medium">Permisos</legend>
                        <div class="max-h-[30rem] space-y-4 overflow-auto rounded-xl border border-white/10 p-4">
                            @foreach ($permissions->groupBy('resource') as $resource => $items)
                                <div>
                                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-teal-200">{{ str_replace('_', ' ', $resource) }}</h3>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        @foreach ($items as $permission)
                                            <label wire:key="bulk-permission-{{ $permission->id }}" class="flex items-center gap-2 rounded-lg bg-white/[.03] px-2 py-1.5 text-xs text-white/80 hover:bg-white/[.07]">
                                                <input wire:model="bulkPermissionIds" type="checkbox" value="{{ $permission->id }}" class="rounded border-white/30 bg-white/10 text-teal-400">
                                                <span>{{ $permission->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @error('bulkPermissionIds')<p class="mt-2 text-xs text-rose-200">{{ $message }}</p>@enderror
                        @error('bulkPermissionIds.*')<p class="mt-2 text-xs text-rose-200">{{ $message }}</p>@enderror
                    </fieldset>
                    <p class="text-xs text-white/45">Puedes seleccionar hasta 250 usuarios en una operación.</p>
                    <button type="submit" class="rounded-xl bg-indigo-500/30 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-500/40 disabled:opacity-50" wire:loading.attr="disabled" wire:target="applyBulkPermissions">
                        <span wire:loading.remove wire:target="applyBulkPermissions">Aplicar a usuarios seleccionados</span>
                        <span wire:loading wire:target="applyBulkPermissions">Aplicando…</span>
                    </button>
                </form>
            </section>

            @if ($actor?->hasPermission('leadsya.usuarios.asignar_clientes'))
                <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur xl:col-start-2">
                    <h2 class="text-lg font-semibold">Agregar o retirar clientes</h2>
                    <p class="mt-1 text-xs text-white/55">Asigna los clientes seleccionados a todos los usuarios marcados o retíralos. Solo aparecerán clientes dentro de tu alcance.</p>
                    <form wire:submit="applyBulkCustomers" class="mt-4 space-y-4">
                        <label class="block text-sm">Operación
                            <select wire:model="bulkCustomerAction" class="mt-1 w-full rounded-xl border-white/10 bg-slate-900/70 text-white focus:border-teal-300 focus:ring-teal-300">
                                <option value="add">Agregar los clientes seleccionados</option>
                                <option value="remove">Retirar los clientes seleccionados</option>
                            </select>
                        </label>
                        @error('bulkCustomerAction')<p class="text-xs text-rose-200">{{ $message }}</p>@enderror

                        <fieldset>
                            <legend class="mb-2 text-sm font-medium">Clientes disponibles</legend>
                            <div class="max-h-72 space-y-1 overflow-auto rounded-xl border border-white/10 p-3">
                                @forelse ($customers as $customer)
                                    <label wire:key="bulk-customer-{{ $customer->id }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm text-white/80 hover:bg-white/[.07]">
                                        <input wire:model="bulkCustomerIds" type="checkbox" value="{{ $customer->id }}" class="rounded border-white/30 bg-white/10 text-teal-400">
                                        <span>{{ $customer->name }}</span>
                                    </label>
                                @empty
                                    <p class="p-2 text-sm text-white/50">No tienes clientes disponibles para asignar.</p>
                                @endforelse
                            </div>
                            @error('bulkCustomerIds')<p class="mt-2 text-xs text-rose-200">{{ $message }}</p>@enderror
                            @error('bulkCustomerIds.*')<p class="mt-2 text-xs text-rose-200">{{ $message }}</p>@enderror
                        </fieldset>
                        <p class="text-xs text-white/45">Se requiere al menos un cliente asociado para cada usuario regular. La operación no modifica sus roles ni permisos.</p>
                        <button type="submit" class="rounded-xl bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950 transition hover:bg-teal-400 disabled:opacity-50" wire:loading.attr="disabled" wire:target="applyBulkCustomers">
                            <span wire:loading.remove wire:target="applyBulkCustomers">Aplicar clientes a usuarios seleccionados</span>
                            <span wire:loading wire:target="applyBulkCustomers">Aplicando…</span>
                        </button>
                    </form>
                </section>
            @endif
        </div>
    @endif
</div>
