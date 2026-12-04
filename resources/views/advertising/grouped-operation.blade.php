@php
    $labels = ['succeeded' => 'Confirmada', 'partial' => 'Parcial', 'failed' => 'Rechazada', 'queued' => 'En cola', 'running' => 'Procesando', 'unknown' => 'Sin confirmar', 'external' => 'Requiere plataforma'];
    $resourceLabels = $editor->resources('meta');
    $nodeLabels = ['confirmed' => 'Confirmado por Meta', 'rejected' => 'Rechazado por Meta', 'interrupted' => 'Envío interrumpido', 'unknown' => 'Resultado sin confirmar', 'external' => 'Requiere plataforma', 'running' => 'Enviando', 'queued' => 'Pendiente de envío', 'unsent' => 'Sin enviar'];
    $actor = auth()->user();
    $state = $groupedLog['status'];
    $attempts = collect([$record])->concat($groupedLog['attempts']);
@endphp
<div class="flex flex-wrap items-center gap-2 text-white">
    <span class="font-semibold">{{ $record->action === 'duplicate' ? 'Duplicar en Meta' : 'Crear en Meta' }} · {{ $resourceLabels[$record->resource] ?? $record->resource }}</span>
    <span class="rounded-md border px-2 py-1 text-xs font-semibold {{ $state === 'succeeded' ? 'border-emerald-200/15 bg-emerald-500/10 text-emerald-100' : 'border-amber-200/15 bg-amber-500/10 text-amber-100' }}">{{ $labels[$state] }}</span>
</div>
<p class="mt-1 text-xs text-white/60">{{ $record->actor_name }} · {{ $record->created_at->format('d/m/Y H:i:s T') }} · Cliente {{ $record->customer_id }} · Meta · Cuenta {{ $record->account }}</p>
<p class="mt-2 text-sm text-white/85">
    Confirmados por Meta · Campañas {{ $groupedLog['confirmed']['campaign'] }} de {{ $groupedLog['planned']['campaign'] }}
    · Conjuntos {{ $groupedLog['confirmed']['group'] }} de {{ $groupedLog['planned']['group'] }}
    · Anuncios {{ $groupedLog['confirmed']['ad'] }} de {{ $groupedLog['planned']['ad'] }}
</p>
<details @if(in_array($state, ['partial', 'failed', 'unknown', 'external'], true)) open @endif class="mt-3 rounded-xl border border-white/10 bg-slate-950/40 p-3 text-sm">
    <summary class="cursor-pointer font-semibold text-violet-200 hover:text-white">Ver configuración y resultado actual</summary>
    <ul class="mt-3 space-y-3">
        @foreach($groupedLog['nodes'] as $node)
            @php
                $step = $node['step'];
                $owner = $node['operation'];
                $result = $node['result'];
                $partialRetry = $actor && $node['key'] && $owner->canCorrect($actor, $node['key']);
                $fullRetry = $actor && $node['failure'] && $owner->canCorrect($actor);
            @endphp
            <li class="min-w-0 rounded-lg border border-white/10 p-3">
                <p class="break-words font-semibold text-white">{{ $resourceLabels[$step['resource']] ?? $step['resource'] }} · {{ $step['name'] }}</p>
                <p class="mt-1 break-words text-xs font-semibold {{ $result ? 'text-emerald-200' : 'text-amber-200' }}">{{ $nodeLabels[$node['status']] }}@if($result) · ID {{ $result['id'] }}@endif</p>
                @if($node['failure'])
                    <p class="mt-1 whitespace-pre-line break-words text-sm text-amber-100">{{ $node['failure']['user_message'] ?? $node['failure']['technical_message'] ?? $owner->message }}</p>
                    @if(isset($node['failure']['code']))
                        <p class="mt-1 text-xs text-white/75">Código {{ $node['failure']['code'] }}@if(isset($node['failure']['subcode'])) · Subcódigo {{ $node['failure']['subcode'] }}@endif</p>
                    @endif
                @endif
                @if($partialRetry || $fullRetry)
                    @include('advertising.retry-actions', ['record' => $owner, 'retryResource' => $partialRetry ? $step['resource'] : $owner->resource, 'retryStep' => $partialRetry ? $node['key'] : null])
                @endif
                @if($result)
                    @include('advertising.operation-child-link')
                @endif
                @if(!empty($step['parent']))<p class="mt-1 break-words text-xs text-white/60">Dentro de {{ $step['parent'] }}</p>@endif
                @include('advertising.reviewed-settings')
            </li>
        @endforeach
    </ul>
</details>
<details class="mt-3 rounded-xl border border-white/10 bg-slate-950/40 p-3 text-sm">
    <summary class="cursor-pointer font-semibold text-violet-200 hover:text-white">Historial de intentos ({{ $attempts->count() }})</summary>
    <ol class="mt-2 divide-y divide-white/10">
        @foreach($attempts as $attempt)
            @php
                $attemptFailure = \App\Services\Advertising\AdvertisingFailure::details($attempt);
                $attemptMessage = $attemptFailure['user_message'] ?? $attemptFailure['technical_message'] ?? $attempt->message;
            @endphp
            <li class="py-2">
                <p class="font-semibold text-white/90">{{ $loop->first ? 'Envío original' : 'Reintento' }} · {{ $labels[$attempt->status] ?? $attempt->status }} · {{ $attempt->actor_name }} · {{ $attempt->created_at->format('d/m/Y H:i:s T') }}</p>
                @if($attemptMessage)
                    <p class="mt-1 break-words text-xs text-white/75">{{ $attemptMessage }}</p>
                @endif
                @if(isset($attemptFailure['code']) || $attempt->provider_request_id)
                    <p class="mt-1 break-words text-xs text-white/65">
                        @if(isset($attemptFailure['code'])) Código {{ $attemptFailure['code'] }}@if(isset($attemptFailure['subcode'])) · Subcódigo {{ $attemptFailure['subcode'] }}@endif @endif
                        @if($attempt->provider_request_id) · Referencia {{ $attempt->provider_request_id }} @endif
                    </p>
                @endif
                <details class="mt-2 text-xs">
                    <summary class="cursor-pointer text-violet-200">Configuración de este intento</summary>
                    @foreach($attempt->before['configuracion_revisada'] ?? [] as $step)
                        <div class="mt-2">
                            <p class="break-words font-semibold text-white/90">{{ $resourceLabels[$step['resource']] ?? $step['resource'] }} · {{ $step['name'] }}</p>
                            @include('advertising.reviewed-settings')
                        </div>
                    @endforeach
                </details>
            </li>
        @endforeach
    </ol>
</details>
