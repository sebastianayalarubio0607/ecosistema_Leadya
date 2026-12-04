<x-app-layout>
    <div class="mx-auto max-w-[1800px] space-y-6 p-4 text-white sm:p-6 [color-scheme:dark]">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <a href="{{ route('advertising.index', $context) }}" class="text-sm font-semibold text-violet-200 hover:text-white">Volver a {{ strtolower($title) }}</a>
                <h1 class="mt-1 text-3xl font-bold text-white">{{ $row['name'] }}</h1>
                <p class="mt-1 text-sm text-white/60">{{ $account->customer->name }} · {{ $account->platform === 'meta' ? 'Meta Ads' : 'Google Ads' }} · {{ $account->label }} · {{ $row['id'] }}</p>
            </div>
            @include('advertising.navigation')
        </header>

        <section class="space-y-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-5 sm:p-6">
            <h2 class="text-xl font-bold text-white">Configuración consultada</h2>
            @if($account->platform === 'google' && ($row['data']['context_type'] ?? null) === 'VIDEO')
                <p class="rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100">Algunos tipos de campaña de video requieren cambios en Google Ads.</p>
            @endif
            @forelse($settings as $section => $values)
                <section class="rounded-xl border border-white/10 bg-slate-950/40 p-4">
                    <h3 class="mb-3 text-sm font-semibold text-violet-100">{{ $section }}</h3>
                    <dl class="grid gap-3 sm:grid-cols-2">
                        @foreach($values as $label => $value)
                            <div class="min-w-0">
                                <dt class="text-xs text-white/60">{{ $label }}</dt>
                                <dd class="whitespace-pre-line break-words text-sm text-white/90">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @empty
                <p class="text-sm text-white/65">La plataforma no devolvió campos para este recurso.</p>
            @endforelse
            @if($editor->supports($account->platform, $resource, 'update') && !in_array($row['status'], ['REMOVED', 'DELETED'], true) && auth()->user()->hasPermission('leadsya.gestion_publicitaria.actualizar'))
                <a href="{{ route('advertising.edit', ['id' => $row['id']] + $context) }}" class="inline-block rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white hover:bg-violet-500">Editar</a>
            @endif
        </section>
        <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            @include('advertising.external', ['resourceId' => $row['id']])
        </section>
    </div>
</x-app-layout>
