<x-app-layout>
    <div class="mx-auto max-w-[1800px] space-y-6 p-4 text-white sm:p-6 [color-scheme:dark]">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="text-3xl font-bold text-white">{{ $isAlerts ? 'Alertas publicitarias' : 'Bitácora publicitaria' }}</h1>
            @include('advertising.navigation')
        </header>
        <section class="divide-y divide-white/10 overflow-hidden rounded-2xl border border-white/10 bg-zinc-950/25">
            @forelse($records as $record)
                <article class="flex flex-col gap-3 p-5 hover:bg-white/[.03] sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        @php
                            $groupedLog = \App\Services\Advertising\AdvertisingLog::grouped($record);
                        @endphp
                        @if($groupedLog)
                            @include('advertising.grouped-operation')
                        @else
                            @include('advertising.operation-summary')
                            @if($record->status === 'external')
                                <a class="mt-2 inline-flex rounded-lg border border-violet-300/20 bg-violet-500/10 px-3 py-1.5 text-xs font-semibold text-violet-100 hover:bg-violet-500/20" href="{{ route('advertising.index', ['customer_id' => $record->customer_id, 'connection' => $record->platform.':'.$record->account, 'resource' => $record->resource, 'page' => $record->page_id]) }}">Ir a la cuenta publicitaria</a>
                            @endif
                            @if(in_array($record->action, ['compose', 'duplicate'], true))
                            @include('advertising.meta-operation-details')
                            @elseif(!$isAlerts)
                            @if($record->provider_request_id)<p class="mt-1 break-all text-xs text-white/55">Referencia de la plataforma {{ $record->provider_request_id }}</p>@endif
                            @if($record->before || $record->after)
                                <details class="mt-3 rounded-xl border border-white/10 bg-slate-950/40 p-3 text-xs">
                                    <summary class="cursor-pointer font-semibold text-violet-200 hover:text-white">Ver valores de la operación</summary>
                                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                                        <div class="min-w-0"><p class="font-semibold text-white/75">Valores consultados antes</p><pre class="mt-1 max-h-72 overflow-auto rounded-lg border border-white/10 bg-slate-950/50 p-3 text-white/80">{{ $record->before ? json_encode($record->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '—' }}</pre></div>
                                        <div class="min-w-0"><p class="font-semibold text-white/75">Cambios enviados y confirmados</p><pre class="mt-1 max-h-72 overflow-auto rounded-lg border border-white/10 bg-slate-950/50 p-3 text-white/80">{{ $record->after ? json_encode($record->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '—' }}</pre></div>
                                    </div>
                                </details>
                            @endif
                            @endif
                        @endif
                    </div>
                    @if($isAlerts)
                        @if(!$record->read_at)
                            <form method="POST" action="{{ route('advertising.alert-read', $record->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rounded-lg border border-white/10 px-3 py-1.5 text-sm font-semibold text-white/80 hover:bg-white/10">Marcar como leída</button>
                            </form>
                        @else
                            <span class="text-xs font-semibold text-white/55">Leída</span>
                        @endif
                    @endif
                </article>
            @empty
                <p class="px-5 py-8 text-center text-sm text-white/50">{{ $isAlerts ? 'No tienes alertas publicitarias.' : 'Todavía no hay operaciones registradas.' }}</p>
            @endforelse
            @if($records->hasPages())<div class="p-4">{{ $records->links('advertising.pagination') }}</div>@endif
        </section>
    </div>
</x-app-layout>
