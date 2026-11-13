@extends('meta.layout')

@section('title', 'Procesar leads por lotes')
@section('subtitle', 'Selecciona un cliente, una integración activa y los leads que deseas procesar')

@section('header_actions')
    <a href="{{ route('leads-module.index') }}" class="inline-flex min-h-10 items-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm text-white/80 transition hover:bg-white/15">Volver al menú de Leads</a>
@endsection

@section('content')
    <div class="space-y-4">
        @if(session('status'))
            <div role="status" class="rounded-xl border border-emerald-300/25 bg-emerald-500/15 px-4 py-3 text-sm font-medium text-emerald-100">{{ session('status') }}</div>
        @endif

        @if($activeBatch)
            <div id="lead-batch-progress" data-status-url="{{ route('leads-module.batch.status', ['batchId' => $activeBatch->id]) }}" data-total="{{ $activeBatch->total_jobs }}" role="status" aria-live="polite" class="rounded-xl border border-amber-300/25 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span id="lead-batch-progress-text">Lote en proceso: {{ $activeBatch->total_jobs - $activeBatch->pending_jobs }} de {{ $activeBatch->total_jobs }} leads procesados. No inicies otro lote hasta que termine.</span>
                    <span id="lead-batch-progress-failed" class="text-amber-100/70">Errores: {{ $activeBatch->failed_jobs }}</span>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-black/20">
                    <div id="lead-batch-progress-bar" class="h-full rounded-full bg-amber-300 transition-all" style="width: {{ $activeBatch->total_jobs > 0 ? round((($activeBatch->total_jobs - $activeBatch->pending_jobs) / $activeBatch->total_jobs) * 100) : 0 }}%"></div>
                </div>
            </div>
        @endif

        <section class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
                <div class="mb-3 flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-500/20 text-sm font-semibold text-indigo-100">1</span>
                    <div>
                        <h2 class="font-semibold text-white">Selecciona el cliente</h2>
                        <p class="text-xs text-white/55">Primero elige el cliente cuyos leads vas a procesar.</p>
                    </div>
                </div>
                <form method="GET" action="{{ route('leads-module.batch.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="min-w-0 flex-1">
                        <label for="customer_id" class="mb-1 block text-sm text-white/70">Cliente</label>
                        <select id="customer_id" name="customer_id" required class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white focus:border-indigo-400 focus:ring-indigo-400">
                            <option value="">Selecciona un cliente</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" @selected($selectedCustomer?->id === $customer->id)>{{ $customer->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm font-semibold text-white/80 transition hover:bg-white/15">Ver integraciones</button>
                </form>
            </div>

            <div @class(['rounded-2xl border p-5 backdrop-blur', 'border-white/10 bg-zinc-950/25' => $selectedCustomer, 'border-white/5 bg-zinc-950/10 opacity-55' => ! $selectedCustomer])>
                <div class="mb-3 flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-500/20 text-sm font-semibold text-indigo-100">2</span>
                    <div>
                        <h2 class="font-semibold text-white">Selecciona la integración</h2>
                        <p class="text-xs text-white/55">@if($selectedCustomer) Integraciones activas de {{ $selectedCustomer->name }}. @else Elige primero un cliente. @endif</p>
                    </div>
                </div>
                @if($selectedCustomer)
                    @if($integrations->isNotEmpty())
                        <form method="GET" action="{{ route('leads-module.batch.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <input type="hidden" name="customer_id" value="{{ $selectedCustomer->id }}">
                            <div class="min-w-0 flex-1">
                                <label for="integration_id" class="mb-1 block text-sm text-white/70">Integración activa</label>
                                <select id="integration_id" name="integration_id" required class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white focus:border-indigo-400 focus:ring-indigo-400">
                                    <option value="">Selecciona una integración</option>
                                    @foreach($integrations as $integration)
                                        <option value="{{ $integration->id }}" @selected($selectedIntegration?->id === $integration->id)>{{ $integration->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm font-semibold text-white/80 transition hover:bg-white/15">Ver leads</button>
                        </form>
                    @else
                        <p class="rounded-xl border border-amber-300/15 bg-amber-400/5 px-3 py-2 text-sm text-amber-100/80">Este cliente no tiene integraciones activas.</p>
                    @endif
                @endif
            </div>
        </section>

        @if($selectedIntegration && $leads)
            <section class="rounded-2xl border border-white/10 bg-zinc-950/25 p-5 backdrop-blur">
                <form method="GET" action="{{ route('leads-module.batch.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                    <input type="hidden" name="customer_id" value="{{ $selectedCustomer->id }}">
                    <input type="hidden" name="integration_id" value="{{ $selectedIntegration->id }}">
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label for="from" class="mb-1 block text-sm text-white/70">Desde (fecha y hora)</label>
                        <input id="from" type="datetime-local" name="from" value="{{ $filters['from'] ?? '' }}" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white focus:border-indigo-400 focus:ring-indigo-400">
                    </div>
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label for="to" class="mb-1 block text-sm text-white/70">Hasta (fecha y hora)</label>
                        <input id="to" type="datetime-local" name="to" value="{{ $filters['to'] ?? '' }}" class="w-full rounded-xl border-white/10 bg-slate-900/60 text-white focus:border-indigo-400 focus:ring-indigo-400">
                    </div>
                    <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-white/10 bg-white/10 px-4 py-2 text-sm font-semibold text-white/80 transition hover:bg-white/15">Filtrar fechas</button>
                </form>
                @if($errors->has('to'))<p class="mt-2 text-sm text-rose-200">{{ $errors->first('to') }}</p>@endif
            </section>

            <section class="overflow-hidden rounded-2xl border border-white/10 bg-zinc-950/25 backdrop-blur">
                <div class="flex flex-col gap-3 border-b border-white/10 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-500/20 text-sm font-semibold text-indigo-100">3</span>
                            <h2 class="text-lg font-semibold text-white">Leads de {{ $selectedCustomer->name }}</h2>
                        </div>
                        <p class="mt-1 text-sm text-white/60">Integración: {{ $selectedIntegration->name }}. Puedes volver a procesar leads enviados con éxito o con error, además de los que aún no se han enviado.</p>
                    </div>
                    <span class="shrink-0 text-sm text-white/60">{{ $leads->total() }} leads</span>
                </div>

                @if($leads->isNotEmpty())
                    <form id="lead-batch-form" method="POST" action="{{ route('leads-module.batch.process') }}" data-active="{{ $activeBatch ? 'true' : 'false' }}">
                        @csrf
                        <input type="hidden" name="customer_id" value="{{ $selectedCustomer->id }}">
                        <input type="hidden" name="integration_id" value="{{ $selectedIntegration->id }}">
                        <input type="hidden" name="from" value="{{ $filters['from'] ?? '' }}">
                        <input type="hidden" name="to" value="{{ $filters['to'] ?? '' }}">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-white/10 text-left text-sm">
                                <thead class="bg-white/[.03] text-xs uppercase tracking-wide text-white/60">
                                    <tr>
                                            <th class="w-12 px-4 py-3"><input type="checkbox" aria-label="Seleccionar todos los leads disponibles de esta página" @disabled($activeBatch) onchange="document.querySelectorAll('.lead-batch-checkbox:not(:disabled)').forEach((checkbox) => checkbox.checked = this.checked)" class="rounded border-white/30 bg-white/10 text-indigo-400 focus:ring-indigo-400"></th>
                                        <th class="px-4 py-3">Lead</th>
                                        <th class="px-4 py-3">Estado en esta integración</th>
                                        <th class="px-4 py-3">Último intento</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/5 text-white/80">
                                    @foreach($leads as $lead)
                                        @php
                                            $delivery = $lead->leadIntegrations->first();
                                            $deliveryStatus = $delivery?->status;
                                            $isPending = $deliveryStatus === 'pending';
                                            $statusLabel = match ($deliveryStatus) {
                                                'completed' => 'Enviado correctamente',
                                                'failed' => 'Respuesta con error',
                                                'pending' => 'En proceso',
                                                null => 'Sin enviar',
                                                default => ucfirst($deliveryStatus),
                                            };
                                            $statusClass = match ($deliveryStatus) {
                                                'completed' => 'border-emerald-300/20 bg-emerald-500/10 text-emerald-100',
                                                'failed' => 'border-rose-300/20 bg-rose-500/10 text-rose-100',
                                                'pending' => 'border-amber-300/20 bg-amber-500/10 text-amber-100',
                                                default => 'border-white/10 bg-white/5 text-white/70',
                                            };
                                        @endphp
                                        <tr class="transition hover:bg-white/[.03] {{ $isPending ? 'opacity-55' : '' }}">
                                            <td class="px-4 py-3">
                                                <input type="checkbox" name="lead_ids[]" value="{{ $lead->id }}" @disabled($isPending || $activeBatch) class="lead-batch-checkbox rounded border-white/30 bg-white/10 text-indigo-400 focus:ring-indigo-400">
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="font-medium text-white">{{ trim(($lead->name ?? '').' '.($lead->last_name ?? '')) ?: 'Lead #'.$lead->id }}</div>
                                                <div class="text-xs text-white/50">{{ $lead->email ?: 'Sin correo' }} · #{{ $lead->id }}</div>
                                            </td>
                                            <td class="max-w-2xl px-4 py-3">
                                                <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                                                @if($delivery?->answer)
                                                    <div class="mt-2 line-clamp-2 text-xs text-white/55">{{ $isPending ? 'Última respuesta guardada: ' : '' }}{{ $delivery->answer }}</div>
                                                @endif
                                                @if($delivery?->answer_code)
                                                    <div class="mt-1 text-xs text-white/45">Código {{ $delivery->answer_code }}</div>
                                                @endif
                                                @if($isPending)
                                                    <div class="mt-1 text-xs text-amber-100/60">Este lead ya se está procesando.</div>
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-3 text-xs text-white/55">{{ $delivery?->updated_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="flex flex-col gap-3 border-t border-white/10 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-xs text-white/50">Se muestran todos los estados. Los leads que ya están en proceso no se pueden seleccionar. Máximo 100 por envío.</p>
                            <button id="lead-batch-submit" type="submit" @disabled($activeBatch) class="inline-flex min-h-10 items-center justify-center rounded-xl border border-indigo-300/25 bg-indigo-500/20 px-4 py-2 text-sm font-semibold text-indigo-100 transition hover:bg-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-50">{{ $activeBatch ? 'Lote en proceso…' : 'Procesar selección' }}</button>
                        </div>
                    </form>
                    <div class="border-t border-white/10 p-4">{{ $leads->links() }}</div>
                @else
                    <p class="p-5 text-sm text-white/60">Este cliente aún no tiene leads.</p>
                @endif
            </section>
        @endif
    </div>

    <script>
        (() => {
            const form = document.getElementById('lead-batch-form');
            const submit = document.getElementById('lead-batch-submit');
            const progress = document.getElementById('lead-batch-progress');

            if (!form || !submit) return;

            form.addEventListener('submit', (event) => {
                if (form.dataset.active === 'true' || submit.disabled) {
                    event.preventDefault();
                    return;
                }

                if (!confirm('¿Procesar los leads seleccionados en esta integración?')) {
                    event.preventDefault();
                    return;
                }

                submit.disabled = true;
                submit.textContent = 'Encolando lote…';
            });

            if (!progress) return;

            const text = document.getElementById('lead-batch-progress-text');
            const failed = document.getElementById('lead-batch-progress-failed');
            const bar = document.getElementById('lead-batch-progress-bar');
            const poll = async () => {
                try {
                    const response = await fetch(progress.dataset.statusUrl, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) return;

                    const state = await response.json();
                    text.textContent = state.finished
                        ? `Lote terminado: ${state.processed} de ${state.total} leads procesados.`
                        : `Lote en proceso: ${state.processed} de ${state.total} leads procesados. No inicies otro lote hasta que termine.`;
                    failed.textContent = `Errores: ${state.failed}`;
                    bar.style.width = `${state.progress}%`;

                    if (state.finished || state.cancelled) {
                        window.clearInterval(timer);
                        window.setTimeout(() => window.location.reload(), 700);
                        return;
                    }
                } catch (error) {
                    // Se vuelve a consultar en el siguiente intervalo.
                }
            };

            const timer = window.setInterval(poll, 2000);
            poll();
        })();
    </script>
@endsection
