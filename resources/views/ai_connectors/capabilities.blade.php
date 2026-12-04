<details class="rounded-xl border border-white/10 p-3 text-sm text-white/80">
    <summary class="cursor-pointer font-semibold text-white">Ver qué puede hacer la IA</summary>
    @unless($connector->is_active)
        <p class="mt-3 text-amber-200">Conector inactivo. Estos permisos se aplicarán cuando se active.</p>
    @endunless
    <h4 class="mt-3 font-semibold text-white">LeadsQuality</h4>
    <ul class="list-inside list-disc">
        @forelse($connector->allowedToolNames() as $key)
            <li>{{ $tools[$key] }}</li>
        @empty
            <li>Sin consultas habilitadas.</li>
        @endforelse
    </ul>
    @if(array_intersect($connector->allowedToolNames(), array_keys(\App\Models\AiConnector::DELIVERY_PERMISSIONS)))
        <p class="mt-2 text-xs text-white/60">Al habilitar consultas de envíos, vuelve a autorizar la conexión desde tu cliente de IA.</p>
    @endif
    @foreach(\App\Http\Services\AiConnectors\PlatformTools::PLATFORMS as $platform => $label)
        @php($preview = $platformPreview[$platform])
        <h4 class="mt-4 font-semibold text-white">{{ $label }}</h4>
        @forelse($preview['accounts'] as $id => $name)
            <p>{{ $name }} · {{ $id }}</p>
        @empty
            <p>Sin cuentas vinculadas disponibles.</p>
        @endforelse
        <ul class="mt-1 list-inside list-disc">
            @forelse($preview['available'] as $key)
                <li>{{ \App\Http\Services\AiConnectors\PlatformTools::CATALOG[$key][0] }}
                    @if(\App\Http\Services\AiConnectors\PlatformTools::writes($key)) · Confirmación en el chat @endif
                </li>
            @empty
                <li>Sin acciones disponibles.</li>
            @endforelse
            @foreach($preview['warnings'] ?? [] as $warning)
                <li class="text-amber-200">{{ $warning }}</li>
            @endforeach
            @foreach($preview['blocked'] as $key => $reason)
                <li>{{ \App\Http\Services\AiConnectors\PlatformTools::CATALOG[$key][0] }} · {{ $reason }}</li>
            @endforeach
        </ul>
        @if($preview['available'])
            <p class="mt-1 text-xs text-white/60">La plataforma comprueba el acceso de la credencial a cada recurso al ejecutar la acción.</p>
        @endif
    @endforeach
</details>
