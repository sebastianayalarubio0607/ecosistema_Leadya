@php
    $actionLabels = ['create' => 'Crear', 'update' => 'Editar', 'activate' => 'Activar', 'pause' => 'Pausar', 'remove' => $record->resource === 'form' ? 'Archivar' : 'Eliminar', 'external' => 'Abrir plataforma'];
    $stateLabels = ['queued' => 'En cola', 'running' => 'Procesando', 'succeeded' => 'Confirmada', 'failed' => 'Rechazada', 'unknown' => 'Sin confirmar', 'external' => 'Requiere plataforma'];
    $stateStyle = match ($record->status) {
        'succeeded' => 'border-emerald-200/15 bg-emerald-500/10 text-emerald-100',
        'failed' => 'border-rose-200/15 bg-rose-500/10 text-rose-100',
        'queued', 'running', 'unknown', 'external' => 'border-amber-200/15 bg-amber-500/10 text-amber-100',
        default => 'border-white/10 bg-white/5 text-white/70',
    };
@endphp
<div class="flex flex-wrap items-center gap-2 text-white">
    <span class="font-semibold">{{ $actionLabels[$record->action] ?? $record->action }} · {{ $editor->resources($record->platform)[$record->resource] ?? $record->resource }}</span>
    <span class="rounded-md border px-2 py-1 text-xs font-semibold {{ $stateStyle }}">{{ $stateLabels[$record->status] ?? $record->status }}</span>
    @if($record->resource_id)<span class="break-all font-mono text-xs text-white/55">{{ $record->resource_id }}</span>@endif
</div>
<p class="mt-1 text-xs text-white/60">{{ $record->actor_name }} · {{ $record->created_at->format('d/m/Y H:i:s T') }} · Cliente {{ $record->customer_id }} · {{ $record->platform === 'meta' ? 'Meta' : 'Google Ads' }} · Cuenta {{ $record->account }}</p>
@if($record->message)<p class="mt-1 text-sm text-white/80">{{ $record->message }}</p>@endif
