@if($failure)
    <section class="mt-3 space-y-2 rounded-xl border border-amber-200/20 bg-slate-950/45 p-3 text-sm text-white/85">
        <p class="font-semibold text-white">{{ $failure['title'] ?? 'Error de la operación' }}</p>
        @if(!empty($failure['user_message']))
            <p class="whitespace-pre-line break-words">{{ $failure['user_message'] }}</p>
        @elseif($record->message)
            <p class="whitespace-pre-line break-words">{{ $record->message }}</p>
        @endif
        @if(isset($failure['name']))
            <p class="break-words text-xs text-white/75">{{ isset($editor) ? ($editor->resources($record->platform)[$failure['resource']] ?? $failure['resource']) : (['campaign' => 'Campaña', 'group' => 'Conjunto de anuncios', 'ad' => 'Anuncio'][$failure['resource']] ?? $failure['resource']) }} · {{ $failure['name'] }}@if(isset($failure['phase'])) · {{ $failure['phase'] }}@endif</p>
        @endif
        @if(!empty($failure['fields']))
            <p class="break-words text-xs text-white/75"><span class="font-semibold">Campos señalados</span> · {{ implode(', ', $failure['fields']) }}</p>
        @endif
        <p class="break-words"><span class="font-semibold text-amber-100">Qué revisar</span> · {{ $failure['guidance'] }}</p>
        @if(isset($failure['http']) || isset($failure['code']) || !empty($failure['codes']) || !empty($failure['technical_message']) || $record->provider_request_id)
            <details class="rounded-lg border border-white/10 px-3 py-2">
                <summary class="cursor-pointer text-xs font-semibold text-violet-200">Código y detalle técnico @if(isset($failure['code'])) · {{ $failure['code'] }}@if(isset($failure['subcode'])) / {{ $failure['subcode'] }}@endif @endif</summary>
                <div class="mt-2 space-y-1 break-words text-xs text-white/75">
                    @if(isset($failure['http']))<p>HTTP <span class="font-mono">{{ $failure['http'] }}</span></p>@endif
                    @if(isset($failure['code']))<p>Código <span class="font-mono">{{ $failure['code'] }}</span></p>@endif
                    @if(isset($failure['subcode']))<p>Subcódigo <span class="font-mono">{{ $failure['subcode'] }}</span></p>@endif
                    @if(!empty($failure['codes']))<p>Códigos <span class="font-mono">{{ implode(', ', $failure['codes']) }}</span></p>@endif
                    @if(!empty($failure['technical_message']))<p>{{ $failure['technical_message'] }}</p>@endif
                    @if($record->provider_request_id)<p>Referencia <span class="font-mono">{{ $record->provider_request_id }}</span></p>@endif
                </div>
            </details>
        @endif
    </section>
@endif
