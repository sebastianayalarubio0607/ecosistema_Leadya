<x-app-layout>
    <div class="mx-auto max-w-[1800px] space-y-6 p-4 text-white sm:p-6 [color-scheme:dark]">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="text-3xl font-bold text-white">Gestión publicitaria</h1>
            @include('advertising.navigation')
        </header>

        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            <div class="grid gap-4 md:grid-cols-2">
                <form method="GET" action="{{ route('advertising.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <label class="min-w-0 flex-1 text-sm text-white/70">Cliente
                        <select name="customer_id" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300" required>
                            @forelse($customers as $item)
                                <option value="{{ $item->id }}" @selected($item->id === $customer?->id)>{{ $item->name }}</option>
                            @empty
                                <option value="">Sin clientes asignados</option>
                            @endforelse
                        </select>
                    </label>
                    <button type="submit" class="rounded-xl border border-violet-300/25 bg-violet-500/10 px-4 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-500/20 disabled:opacity-50" @disabled($customers->isEmpty())>Cambiar cliente</button>
                </form>
                @if($accounts->isNotEmpty())
                    <form method="GET" action="{{ route('advertising.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                        <label class="min-w-0 flex-1 text-sm text-white/70">Cuenta publicitaria
                            <select name="connection" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300">
                                @foreach($accounts as $item)
                                    <option value="{{ $item->platform }}:{{ $item->id }}" @selected($item->platform === $account?->platform && $item->id === $account?->id)>
                                        {{ $item->platform === 'meta' ? 'Meta' : 'Google Ads' }} · {{ $item->label }} @if($item->id !== $item->label) ({{ $item->id }}) @endif
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="rounded-xl border border-violet-300/25 bg-violet-500/10 px-4 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-500/20">Abrir cuenta</button>
                    </form>
                @else
                    <p class="self-end text-sm text-white/65">Vincula una cuenta publicitaria al cliente para consultar sus campañas.</p>
                @endif
            </div>
        </section>

        @if(session('status'))<div role="status" class="rounded-xl border border-emerald-200/15 bg-emerald-500/10 p-4 text-sm text-emerald-100">{{ session('status') }}</div>@endif
        @if($errors->any())<div role="alert" class="rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100">{{ $errors->first() }}</div>@endif

        @if($account)
            @php
                $resource = $context['resource'];
                $permissions = collect(['crear', 'publicar', 'actualizar', 'activar', 'pausar', 'eliminar'])
                    ->mapWithKeys(fn (string $action) => [$action => auth()->user()->hasPermission('leadsya.gestion_publicitaria.'.$action)]);
                $can = fn (string $action) => $permissions->get($action, false);
                $belongsToPage = $resource !== 'form' || $account->page !== null;
                $metaCreationLabels = ['campaign' => 'Crear campaña', 'group' => 'Crear conjuntos', 'ad' => 'Crear anuncios'];
            @endphp
            <section class="overflow-hidden rounded-2xl border border-white/10 bg-zinc-950/25">
                <form method="GET" action="{{ route('advertising.index') }}" class="flex flex-col gap-3 border-b border-white/10 p-5 sm:flex-row sm:flex-wrap sm:items-end">
                    <input type="hidden" name="customer_id" value="{{ $context['customer_id'] }}">
                    <input type="hidden" name="connection" value="{{ $context['connection'] }}">
                    <label class="min-w-0 text-sm text-white/70 sm:min-w-48">Recurso
                        <select name="resource" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300">
                            @foreach($resources as $key => $label)<option value="{{ $key }}" @selected($key === $resource)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    @if($account->platform === 'meta')
                        <label class="min-w-0 text-sm text-white/70 sm:min-w-48">Página de Meta
                            <select name="page" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300">
                                <option value="">Seleccionar página</option>
                                @foreach($pages as $page)<option value="{{ $page->meta_page_id }}" @selected((string) $page->meta_page_id === ($context['page'] ?? null))>{{ $page->name }} ({{ $page->meta_page_id }})</option>@endforeach
                            </select>
                        </label>
                    @endif
                    <label class="text-sm text-white/70">Buscar por ID
                        <input type="text" name="find_id" value="{{ request('find_id') }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300" maxlength="120">
                    </label>
                    @if($editor->parentKind($resource))
                        <label class="text-sm text-white/70">ID del recurso padre
                            <input type="text" name="parent_id" value="{{ $context['parent_id'] ?? '' }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300" inputmode="numeric" maxlength="30">
                        </label>
                    @endif
                    <button type="submit" class="rounded-xl border border-violet-300/25 bg-violet-500/10 px-4 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-500/20">Consultar</button>
                </form>

                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <h2 class="text-xl font-bold text-white">{{ $resources[$resource] }}</h2>
                    @if($belongsToPage && $can('crear') && $can('publicar') && $editor->supports($account->platform, $resource, 'create'))
                        <a href="{{ route('advertising.create', $context) }}" class="rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white hover:bg-violet-500">{{ $account->platform === 'meta' ? ($metaCreationLabels[$resource] ?? 'Crear recurso') : 'Crear recurso' }}</a>
                    @endif
                </div>

                @if($error)
                    <p role="alert" class="mx-5 mb-4 rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100">{{ $error }}</p>
                @elseif(!$belongsToPage)
                    <p class="mx-5 mb-4 text-sm text-white/65">Selecciona la página de Meta para consultar o crear sus formularios.</p>
                @elseif($resource === 'video')
                    <p class="mx-5 mb-4 text-sm text-white/65">Puedes agregar videos mediante una URL pública. El identificador se muestra en Actividad reciente. Para consultar la biblioteca completa, abre Meta Ads Manager.</p>
                @else
                    <div class="overflow-x-auto" tabindex="0" aria-label="Tabla de {{ mb_strtolower($resources[$resource]) }}">
                        <table class="w-full min-w-[640px] text-left text-sm text-white/80">
                            <thead class="bg-violet-600 text-xs uppercase text-white/90">
                                <tr><th scope="col" class="p-3">Nombre / ID</th><th scope="col" class="p-3">Tipo / padre</th><th scope="col" class="p-3">Estado</th><th scope="col" class="p-3">Acciones</th></tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                @forelse($listing['rows'] as $row)
                                    @php
                                        $rowContext = ['id' => $row['id']] + $context;
                                        $isRemoved = in_array($row['status'], ['REMOVED', 'DELETED'], true);
                                        $isActive = in_array($row['status'], ['ACTIVE', 'ENABLED'], true);
                                        $archiveLabel = $resource === 'form' ? 'Archivar' : 'Eliminar';
                                        $child = match ($resource) {
                                            'campaign' => ($row['type'] ?? null) === 'PERFORMANCE_MAX' ? 'asset-group' : 'group',
                                            'group' => 'ad',
                                            'asset-group' => 'asset-group-asset',
                                            default => null,
                                        };
                                    @endphp
                                    <tr class="hover:bg-white/[.03]">
                                        <th scope="row" class="p-3 font-normal">
                                            <div class="font-semibold text-white">{{ $row['name'] }}</div>
                                            <div class="font-mono text-xs text-white/55">{{ $row['id'] }}</div>
                                            @if($child && isset($resources[$child]) && ctype_digit($row['id']))
                                                <a href="{{ route('advertising.index', array_replace($context, ['resource' => $child, 'parent_id' => $row['id']])) }}" class="text-xs font-semibold text-violet-200 hover:text-white">Ver {{ strtolower($resources[$child]) }}</a>
                                            @endif
                                        </th>
                                        <td class="p-3">{{ $row['type'] ?? '—' }} @if($row['parent'])<div class="text-xs text-white/55">{{ $row['parent'] }}</div>@endif</td>
                                        <td class="p-3">{{ $row['status'] ?? '—' }} @if($row['delivery'] && $row['delivery'] !== $row['status'])<div class="text-xs text-white/55">{{ $row['delivery'] }}</div>@endif</td>
                                        <td class="p-3">
                                            @if($row['id'] !== '')
                                                <div class="flex flex-wrap items-start gap-2">
                                                    <a class="rounded-lg border border-white/10 px-3 py-1.5 text-white/90 hover:bg-white/10" href="{{ route('advertising.show', $rowContext) }}">Ver</a>
                                                    @if(!$isRemoved && $row['status'] !== 'ARCHIVED' && $account->platform === 'meta' && in_array($resource, ['campaign', 'group', 'ad'], true) && $can('crear') && $can('publicar'))
                                                        <a class="rounded-lg border border-violet-300/20 px-3 py-1.5 text-violet-100 hover:bg-violet-500/20" href="{{ route('advertising.meta-compose', $context + ['copy_id' => $row['id']]) }}">Duplicar</a>
                                                    @endif
                                                    @if(!$isRemoved && $can('actualizar') && $editor->supports($account->platform, $resource, 'update'))
                                                        <a class="rounded-lg bg-white/10 px-3 py-1.5 text-white hover:bg-white/15" href="{{ route('advertising.edit', $rowContext) }}">Editar</a>
                                                    @endif
                                                    @foreach(['activate' => ['activar', 'Activar'], 'pause' => ['pausar', 'Pausar'], 'remove' => ['eliminar', $archiveLabel]] as $action => [$permission, $label])
                                                        @continue($isRemoved || !$can($permission) || !$editor->supports($account->platform, $resource, $action))
                                                        @continue(($action === 'activate' && $isActive) || ($action === 'pause' && !$isActive) || ($action === 'remove' && $row['status'] === 'ARCHIVED'))
                                                        <form method="POST" action="{{ route('advertising.'.$action, $rowContext) }}" @if($action !== 'remove') onsubmit="return confirm('{{ $label }} este recurso en la plataforma publicitaria?')" @endif>
                                                            @csrf
                                                            <input type="hidden" name="operation_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                            @if($action === 'remove')
                                                                @method('DELETE')
                                                                <details>
                                                                    <summary class="cursor-pointer rounded-lg border border-rose-200/20 px-3 py-1.5 text-rose-100 hover:bg-rose-200/10">{{ $label }}</summary>
                                                                    <label class="my-2 flex items-center gap-2 text-xs text-rose-100"><input type="checkbox" name="confirm" value="1" class="rounded border-white/20 bg-slate-900/60 text-violet-600 focus:ring-violet-300" required> Confirmo {{ strtolower($label) }} en la plataforma</label>
                                                                    <button class="rounded-lg border border-rose-200/20 px-3 py-1.5 text-xs font-semibold text-rose-100 hover:bg-rose-200/10">Confirmar</button>
                                                                </details>
                                                            @else
                                                                <button class="rounded-lg border border-violet-300/20 bg-violet-500/10 px-3 py-1.5 text-violet-100 hover:bg-violet-500/20">{{ $label }}</button>
                                                            @endif
                                                        </form>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-8 text-center text-white/50">No hay recursos para mostrar.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($listing['next'])
                        <div class="border-t border-white/10 p-4">
                            <a href="{{ route('advertising.index', $context + ['cursor' => $listing['next']]) }}" class="inline-flex rounded-lg border border-violet-300/20 bg-violet-500/10 px-3 py-1.5 text-sm font-semibold text-violet-100 hover:bg-violet-500/20">Siguiente página</a>
                        </div>
                    @endif
                @endif

                <div class="border-t border-white/10 p-5">
                    @include('advertising.external')
                    <p class="mt-2 text-xs text-white/60">Si una opción exige la interfaz original, abrirla desde aquí dejará un registro y una alerta.</p>
                </div>
            </section>

            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-xl font-bold text-white">Actividad reciente</h2>
                    <a href="{{ route('advertising.index', $context) }}" class="rounded-lg border border-white/10 px-3 py-1.5 text-sm font-semibold text-white/80 hover:bg-white/10">Actualizar</a>
                </div>
                @forelse($recent as $record)
                    <div class="mt-3 border-t border-white/10 pt-3 text-sm">
                        @php
                            $groupedLog = \App\Services\Advertising\AdvertisingLog::grouped($record);
                        @endphp
                        @if($groupedLog)
                            @include('advertising.grouped-operation')
                        @else
                            @include('advertising.operation-summary')
                            @if(in_array($record->action, ['compose', 'duplicate'], true))
                                @include('advertising.meta-operation-details')
                            @endif
                        @endif
                    </div>
                @empty
                    <p class="mt-2 text-sm text-white/60">Todavía no has registrado operaciones en esta cuenta.</p>
                @endforelse
            </section>
        @endif
    </div>
</x-app-layout>
