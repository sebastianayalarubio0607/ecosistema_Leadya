@php
    $progress = $record->compositionProgress();
    $failure = \App\Services\Advertising\AdvertisingFailure::details($record);
    $reviewedSteps = collect($record->before['configuracion_revisada'] ?? []);
    $hasIncidentStep = $reviewedSteps->contains(fn ($step) => isset($step['step']) && $step['step'] === ($progress['incident']['step'] ?? null));
    $actor = auth()->user();
    $canRetryAll = $actor && $record->canCorrect($actor);
    $shownResultIds = array_column(array_intersect_key($progress['done'], array_flip($reviewedSteps->pluck('step')->filter()->all())), 'id');
    $otherResults = collect($record->after['resultados'] ?? [])->reject(fn ($result) => in_array($result['id'], $shownResultIds, true));
@endphp
<details @if(in_array($record->status, ['failed', 'partial', 'unknown'], true)) open @endif class="mt-3 rounded-xl border border-white/10 bg-slate-950/40 p-3 text-sm">
    <summary class="cursor-pointer font-semibold text-violet-200 hover:text-white">Ver configuración revisada y resultado</summary>
    <ul class="mt-3 space-y-3">
        @foreach($reviewedSteps as $step)
            @php
                $key = $step['step'] ?? null;
                $result = $key ? ($progress['done'][$key] ?? null) : null;
                $isIncident = $key && $key === ($progress['incident']['step'] ?? null);
                $isCurrent = $key && $key === ($progress['current']['step'] ?? null);
                $retryThis = $actor && $key && $record->canCorrect($actor, $key);
                $retryAllHere = $canRetryAll && ($isIncident || (!$hasIncidentStep && $loop->first));
                $retryIdForStep = $key ? ($record->after['step_retries'][$key] ?? null) : null;
                $stepStatus = match (true) {
                    $result !== null => 'Confirmado por Meta',
                    $isIncident && $record->status === 'unknown' => 'Resultado sin confirmar',
                    $isIncident && isset($progress['incident']['code']) => 'Rechazado por Meta',
                    $isIncident => 'Envío interrumpido',
                    $isCurrent => 'Enviando',
                    $key && $record->status !== 'succeeded' => $record->status === 'queued' || $record->status === 'running' ? 'Pendiente de envío' : 'Sin enviar',
                    default => null,
                };
            @endphp
            <li class="min-w-0 rounded-lg border border-white/10 p-3">
                <p class="break-words font-semibold text-white">{{ $editor->resources('meta')[$step['resource']] ?? $step['resource'] }} · {{ $step['name'] }}</p>
                @if($stepStatus)
                    <p class="mt-1 text-xs font-semibold {{ $result ? 'text-emerald-200' : 'text-amber-200' }}">{{ $stepStatus }}@if($result) · ID {{ $result['id'] }}@endif</p>
                @endif
                @if($isIncident || $retryAllHere)
                    <p class="mt-1 whitespace-pre-line break-words text-sm text-amber-100">{{ $failure['user_message'] ?? $failure['technical_message'] ?? $record->message }}</p>
                    @if(isset($failure['code']))
                        <p class="mt-1 break-words text-xs text-white/75">Código {{ $failure['code'] }}@if(isset($failure['subcode'])) · Subcódigo {{ $failure['subcode'] }}@endif</p>
                    @endif
                @elseif($result)
                    <p class="mt-1 text-xs text-white/75">Meta aceptó este recurso con estado inicial pausado.</p>
                    @include('advertising.operation-child-link')
                @elseif($stepStatus === 'Sin enviar')
                    <p class="mt-1 break-words text-xs text-white/75">{{ isset($progress['incident']['name']) ? 'El envío se detuvo en '.$progress['incident']['name'].'.' : 'La operación se detuvo antes de enviar este recurso.' }}</p>
                @endif
                @if($retryThis)
                    @include('advertising.retry-actions', ['retryResource' => $step['resource'], 'retryStep' => $key])
                @elseif($retryAllHere)
                    @include('advertising.retry-actions', ['retryResource' => $record->resource])
                @elseif($retryIdForStep)
                    <p class="mt-2 break-all text-xs font-semibold text-violet-200">Reintento registrado · {{ $retryIdForStep }}</p>
                @endif
                @if($step['parent'])<p class="mt-1 break-words text-xs text-white/60">Dentro de {{ $step['parent'] }}</p>@endif
                @include('advertising.reviewed-settings')
            </li>
        @endforeach
    </ul>
    @if($otherResults->isNotEmpty())
        <h3 class="mt-4 font-semibold text-white">Otros recursos confirmados por Meta</h3>
        <ul class="mt-2 space-y-1">
            @foreach($otherResults as $result)
                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 break-words text-xs text-white/70">
                    <span>{{ $editor->resources('meta')[$result['resource']] ?? $result['resource'] }} · {{ $result['name'] }} · ID {{ $result['id'] }}@if(isset($result['parent'])) · ID del padre {{ $result['parent'] }}@endif</span>
                    @include('advertising.operation-child-link')
                </li>
            @endforeach
        </ul>
    @endif
    @if(isset($record->before['reintento_de']))
        <p class="mt-3 break-all text-xs text-white/60">Reenvío del intento {{ $record->before['reintento_de'] }}@if(isset($record->before['paso_reintentado'])) · Recurso pendiente {{ $record->before['paso_reintentado'] }}@endif</p>
    @endif
    @if(isset($record->after['retry_id']))
        <p class="mt-3 break-all text-xs text-white/60">Nuevo intento {{ $record->after['retry_id'] }}</p>
    @endif
    @if($record->finished_at)<p class="mt-3 text-xs text-white/60">Resultado registrado el {{ $record->finished_at->format('d/m/Y H:i:s T') }}</p>@endif
</details>
