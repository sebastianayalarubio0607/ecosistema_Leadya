<div class="mx-auto max-w-[1800px] space-y-6 p-4 sm:p-6">
    <header>
        <a href="{{ route('google-ads.index') }}" wire:navigate class="text-sm font-medium text-teal-100/80 hover:text-white">← Google Ads</a>
        <h1 class="mt-3 text-3xl font-bold text-white">Google Analytics y Tag Manager</h1>
        <p class="mt-2 text-sm text-white/60">Gestiona la conexión de lectura y asigna cada propiedad o contenedor a un cliente.</p>
    </header>

    @if ($notice !== '')<div class="rounded-2xl border border-emerald-300/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">{{ $notice }}</div>@endif
    @error('google_analytics')<div class="rounded-2xl border border-rose-300/20 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">{{ $message }}</div>@enderror

    <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-white/50">Refresh Token compartido</p>
            <p class="mt-1 text-lg font-semibold {{ $credential?->refresh_token ? 'text-emerald-100' : 'text-amber-100' }}">{{ $credential?->refresh_token ? 'Configurado' : 'Pendiente en credenciales de Google Ads' }}</p>
            <p class="mt-2 max-w-3xl text-sm text-white/60">Se usa el mismo token para Google Ads, Analytics y Tag Manager. Genéralo en <a href="https://developers.google.com/oauthplayground" target="_blank" rel="noreferrer" class="text-teal-200 underline">OAuth Playground</a> con acceso Offline y los scopes <code class="text-teal-100">adwords</code>, <code class="text-teal-100">analytics.readonly</code> y <code class="text-teal-100">tagmanager.readonly</code>. Pégalo en el campo Refresh Token de las credenciales de Google Ads.</p>
            <p class="mt-2 text-xs text-white/45">Última sincronización: {{ $credential?->google_analytics_last_synced_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Aún no realizada' }}</p>
        </div>
        <div class="flex flex-wrap gap-3">
            @if ($credential)
                <a href="{{ route('google-ads.credentials.edit', $credential) }}" class="inline-flex min-h-11 items-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm font-semibold text-white hover:bg-white/15">Editar credenciales</a>
            @endif
            <button type="button" wire:click="syncAssets" wire:loading.attr="disabled" class="inline-flex min-h-11 items-center rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-60">
                <span wire:loading.remove wire:target="syncAssets">Sincronizar propiedades y contenedores</span>
                <span wire:loading wire:target="syncAssets">Sincronizando…</span>
            </button>
        </div>
    </section>

    <section class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-2"><div><h2 class="text-xl font-bold text-white">Propiedades GA4</h2><p class="mt-1 text-sm text-white/55">Cada propiedad pertenece a un único cliente.</p></div><span class="text-sm text-white/55">{{ $properties->count() }} encontradas</span></div>
        <div class="overflow-x-auto rounded-2xl border border-white/10 bg-zinc-950/25 backdrop-blur">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-white/5 text-xs uppercase tracking-wide text-white/55"><tr><th class="px-4 py-3">Propiedad</th><th class="px-4 py-3">ID</th><th class="px-4 py-3">Cuenta</th><th class="px-4 py-3">Clientes asociados</th></tr></thead>
                <tbody class="divide-y divide-white/5 text-white/80">
                    @forelse ($properties as $property)
                        <tr><td class="px-4 py-3 font-medium text-white">{{ $property->display_name }}</td><td class="px-4 py-3 font-mono text-xs">{{ $property->google_property_id }}</td><td class="px-4 py-3">{{ $property->parent_account_name ?: $property->google_account_id }}</td><td class="px-4 py-3">@forelse($property->customers as $customer)<span class="mr-1 inline-flex rounded-lg border border-white/10 bg-white/5 px-2 py-1 text-xs">{{ $customer->name }}</span>@empty<span class="text-white/45">Sin asignar</span>@endforelse</td></tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-white/50">Sin propiedades sincronizadas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-2"><div><h2 class="text-xl font-bold text-white">Contenedores GTM</h2><p class="mt-1 text-sm text-white/55">Se conservan por separado de las propiedades de Analytics.</p></div><span class="text-sm text-white/55">{{ $containers->count() }} encontrados</span></div>
        <div class="overflow-x-auto rounded-2xl border border-white/10 bg-zinc-950/25 backdrop-blur">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-white/5 text-xs uppercase tracking-wide text-white/55"><tr><th class="px-4 py-3">Contenedor</th><th class="px-4 py-3">ID GTM</th><th class="px-4 py-3">Cuenta</th><th class="px-4 py-3">Clientes asociados</th></tr></thead>
                <tbody class="divide-y divide-white/5 text-white/80">
                    @forelse ($containers as $container)
                        <tr><td class="px-4 py-3 font-medium text-white">{{ $container->display_name }}</td><td class="px-4 py-3 font-mono text-xs">{{ $container->public_container_id ?: $container->google_container_id }}</td><td class="px-4 py-3">{{ $container->google_account_id }}</td><td class="px-4 py-3">@forelse($container->customers as $customer)<span class="mr-1 inline-flex rounded-lg border border-white/10 bg-white/5 px-2 py-1 text-xs">{{ $customer->name }}</span>@empty<span class="text-white/45">Sin asignar</span>@endforelse</td></tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-white/50">Sin contenedores sincronizados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
