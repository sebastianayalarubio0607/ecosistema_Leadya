@foreach(\App\Http\Services\AiConnectors\PlatformTools::PLATFORMS as $platform => $label)
    @php
        $binding = session()->hasOldInput() ? old("platform_bindings.$platform", []) : ($connector->platform_bindings[$platform] ?? []);
        $options = $platformOptions[$platform];
    @endphp
    <fieldset class="space-y-3 border-t border-white/10 pt-4">
        <legend class="font-semibold text-white">Permisos de {{ $label }}</legend>
        <label class="block text-sm text-white/70">Credencial registrada
            <select name="platform_bindings[{{ $platform }}][credential_id]" class="w-full rounded-xl border-white/10 bg-slate-900 text-white">
                <option value="">Sin vincular</option>
                @foreach($options['credentials'] as $id => $name)
                    <option value="{{ $id }}" @selected((string) ($binding['credential_id'] ?? '') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <fieldset>
            <legend class="text-sm text-white/70">Cuentas vinculadas</legend>
            @forelse($options['accounts'] as $id => $name)
                <label class="block text-sm text-white/80">
                    <input type="checkbox" name="platform_bindings[{{ $platform }}][accounts][]" value="{{ $id }}" @checked(in_array((string) $id, (array) ($binding['accounts'] ?? []), true))>
                    {{ $name }} · {{ $id }}
                </label>
            @empty
                <p class="text-sm text-white/60">Sin cuentas disponibles.</p>
            @endforelse
        </fieldset>
        <p class="text-sm text-white/70">Los permisos se aplican a todas las cuentas vinculadas. Cada cambio requiere confirmación en el chat.</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach(\App\Http\Services\AiConnectors\PlatformTools::CATALOG as $key => $definition)
                @if(\App\Http\Services\AiConnectors\PlatformTools::platform($key) === $platform)
                    <label class="rounded-xl border border-white/10 p-2 text-sm text-white/80">
                        <input type="checkbox" name="platform_bindings[{{ $platform }}][tools][]" value="{{ $key }}" @checked(in_array($key, (array) ($binding['tools'] ?? []), true))>
                        {{ $definition[0] }}
                    </label>
                @endif
            @endforeach
        </div>
    </fieldset>
@endforeach
