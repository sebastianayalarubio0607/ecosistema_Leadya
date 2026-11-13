<div class="space-y-6 p-6 text-white">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-[.2em] text-white/60">Configuración · Usuarios</p>
            <h1 class="mt-2 text-2xl font-semibold">Perfil de usuario</h1>
            <p class="mt-1 text-sm text-white/65">Datos de la cuenta, permisos asignados e historial de actividad.</p>
        </div>
        <a href="{{ route('configuracion.usuarios.index') }}" wire:navigate class="rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm text-white hover:bg-white/15">Volver a usuarios</a>
    </div>

    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur sm:p-6">
        <div class="flex flex-wrap items-start gap-4">
            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-indigo-500/25 text-xl font-semibold text-indigo-100">
                {{ mb_strtoupper(mb_substr($profileUser->name, 0, 1)) }}
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-semibold">{{ $profileUser->name }}</h2>
                <p class="mt-1 break-all text-sm text-white/60">{{ $profileUser->email }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <span class="rounded-lg border px-2.5 py-1 text-xs {{ $profileUser->estado_logueo === 'activo' ? 'border-emerald-300/20 bg-emerald-500/10 text-emerald-200' : 'border-rose-300/20 bg-rose-500/10 text-rose-200' }}">
                    {{ $profileUser->estado_logueo === 'activo' ? 'Acceso activo' : 'Acceso bloqueado' }}
                </span>
                <span class="rounded-lg border px-2.5 py-1 text-xs {{ $profileUser->estado_suscripcion ? 'border-emerald-300/20 bg-emerald-500/10 text-emerald-200' : 'border-amber-300/20 bg-amber-500/10 text-amber-100' }}">
                    Suscripción {{ $profileUser->estado_suscripcion ? 'activa' : 'inactiva' }}
                </span>
            </div>
        </div>

        <dl class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                <dt class="text-xs uppercase tracking-wide text-white/45">Rol</dt>
                <dd class="mt-1 font-medium">{{ $profileUser->roles->first()?->name ?? 'Sin rol' }}</dd>
            </div>
            <div class="rounded-xl border border-white/10 bg-white/[.03] p-4 sm:col-span-1 lg:col-span-2">
                <dt class="text-xs uppercase tracking-wide text-white/45">Clientes asociados</dt>
                <dd class="mt-1">{{ $profileUser->customers->pluck('name')->join(', ') ?: 'Sin clientes asociados' }}</dd>
            </div>
        </dl>
    </section>

    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur sm:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">Permisos del usuario</h2>
                <p class="mt-1 text-sm text-white/55">Permisos efectivos asignados directamente a esta cuenta.</p>
            </div>
            <span class="rounded-full bg-indigo-500/20 px-3 py-1 text-xs text-indigo-100">{{ $profileUser->permissions->count() }} permisos</span>
        </div>
        <div class="mt-4 flex max-h-52 flex-wrap gap-2 overflow-auto rounded-xl border border-white/10 bg-white/[.02] p-4">
            @forelse ($profileUser->permissions as $permission)
                <span class="rounded-lg border border-white/10 bg-white/5 px-2.5 py-1.5 font-mono text-xs text-white/80">{{ $permission->name }}</span>
            @empty
                <p class="text-sm text-white/50">Este usuario no tiene permisos asignados.</p>
            @endforelse
        </div>
    </section>

    <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur sm:p-6">
        <div>
            <h2 class="text-lg font-semibold">Historial de actividad</h2>
            <p class="mt-1 text-sm text-white/55">Acciones de creación, actualización y eliminación realizadas por este usuario.</p>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-white/10">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-white/5 text-xs uppercase text-white/55">
                    <tr><th class="px-4 py-3">Acción</th><th class="px-4 py-3">Registro</th><th class="px-4 py-3">Campos</th><th class="px-4 py-3">Fecha</th></tr>
                </thead>
                <tbody class="divide-y divide-white/10 text-white/80">
                    @forelse ($activityLogs as $entry)
                        <tr wire:key="activity-{{ $entry->id }}" class="hover:bg-white/[.03]">
                            <td class="px-4 py-3">
                                <span @class([
                                    'inline-flex rounded-lg border px-2 py-1 text-xs font-medium',
                                    'border-emerald-300/20 bg-emerald-500/10 text-emerald-200' => $entry->action === 'crear',
                                    'border-amber-300/20 bg-amber-500/10 text-amber-100' => $entry->action === 'actualizar',
                                    'border-rose-300/20 bg-rose-500/10 text-rose-200' => $entry->action === 'eliminar',
                                ])>{{ ucfirst($entry->action) }}</span>
                            </td>
                            <td class="px-4 py-3"><span class="font-medium">{{ class_basename($entry->subject_type) }}</span><span class="block text-xs text-white/45">ID {{ $entry->subject_id ?? '—' }}</span></td>
                            <td class="max-w-sm px-4 py-3 text-xs text-white/60">{{ collect($entry->changed_fields)->join(', ') ?: '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-white/55">{{ $entry->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-white/50">Todavía no hay acciones registradas para este usuario.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $activityLogs->links() }}</div>
    </section>
</div>
