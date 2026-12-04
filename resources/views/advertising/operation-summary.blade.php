@php
    $actionLabels = ['create' => 'Crear', 'compose' => 'Crear en Meta', 'duplicate' => 'Duplicar en Meta', 'update' => 'Editar', 'activate' => 'Activar', 'pause' => 'Pausar', 'remove' => $record->resource === 'form' ? 'Archivar' : 'Eliminar', 'external' => 'Abrir plataforma'];
    $stateLabels = ['queued' => 'En cola', 'running' => 'Procesando', 'succeeded' => 'Confirmada', 'failed' => 'Rechazada', 'unknown' => 'Sin confirmar', 'external' => 'Requiere plataforma', 'partial' => 'Parcial'];
    $stateStyle = match ($record->status) {
        'succeeded' => 'border-emerald-200/15 bg-emerald-500/10 text-emerald-100',
        'failed' => 'border-rose-200/15 bg-rose-500/10 text-rose-100',
        'queued', 'running', 'unknown', 'external', 'partial' => 'border-amber-200/15 bg-amber-500/10 text-amber-100',
        default => 'border-white/10 bg-white/5 text-white/70',
    };
    $failure = \App\Services\Advertising\AdvertisingFailure::details($record);
    $progress = in_array($record->action, ['compose', 'duplicate'], true) ? $record->compositionProgress() : null;
@endphp
<div class="flex flex-wrap items-center gap-2 text-white">
    <span class="font-semibold">{{ $actionLabels[$record->action] ?? $record->action }} · {{ $editor->resources($record->platform)[$record->resource] ?? $record->resource }}</span>
    <span class="rounded-md border px-2 py-1 text-xs font-semibold {{ $stateStyle }}">{{ $stateLabels[$record->status] ?? $record->status }}</span>
    @if($record->resource_id && !$progress)<span class="break-all font-mono text-xs text-white/55">{{ $record->resource_id }}</span>@endif
</div>
<p class="mt-1 text-xs text-white/60">{{ $record->actor_name }} · {{ $record->created_at->format('d/m/Y H:i:s T') }} · Cliente {{ $record->customer_id }} · {{ $record->platform === 'meta' ? 'Meta' : 'Google Ads' }} · Cuenta {{ $record->account }}</p>
@if($progress && array_sum($progress['planned']) > 0)
    <p class="mt-2 text-sm text-white/85">
        Confirmados por Meta · Campañas {{ $progress['confirmed']['campaign'] }} de {{ $progress['planned']['campaign'] }}
        · Conjuntos {{ $progress['confirmed']['group'] }} de {{ $progress['planned']['group'] }}
        · Anuncios {{ $progress['confirmed']['ad'] }} de {{ $progress['planned']['ad'] }}
    </p>
    @if($record->status === 'succeeded' && $record->action === 'compose' && $progress['planned']['campaign'] > 0 && $progress['planned']['group'] === 0)
        <p class="mt-2 rounded-lg border border-amber-300/50 bg-amber-950/70 p-2 text-sm text-amber-100">La campaña se envió sin conjuntos de anuncios. Abre sus conjuntos para completar la campaña existente.</p>
    @elseif($record->status === 'succeeded' && $record->action === 'compose' && $progress['empty_groups'] > 0)
        <p class="mt-2 rounded-lg border border-amber-300/50 bg-amber-950/70 p-2 text-sm text-amber-100">Conjuntos creados sin anuncios: {{ $progress['empty_groups'] }}. Abre el conjunto correspondiente para agregar sus anuncios.</p>
    @endif
@endif
@if($failure)
    @include('advertising.operation-error')
    @if($record->platform === 'meta' && $record->resource === 'group' && $record->action === 'update' && $record->status === 'failed' && $record->resource_id
        && \App\Services\Advertising\MetaLocations::isConflict($failure) && auth()->user()?->hasPermission('leadsya.gestion_publicitaria.actualizar'))
        <a href="{{ route('advertising.edit', ['id' => $record->resource_id, 'customer_id' => $record->customer_id, 'connection' => 'meta:'.$record->account, 'resource' => 'group', 'page' => $record->page_id]) }}#advertising-geo"
            class="mt-2 inline-flex rounded-lg border border-violet-300/20 bg-violet-500/10 px-3 py-1.5 text-xs font-semibold text-violet-100 hover:bg-violet-500/20">Corregir ubicaciones</a>
    @endif
@elseif($record->message)
    <p class="mt-1 text-sm text-white/80">{{ $record->message }}</p>
@endif
@if(empty($record->before['configuracion_revisada']) && auth()->user() && $record->canCorrect(auth()->user()))
    @include('advertising.retry-actions', ['retryResource' => $record->resource])
@endif
