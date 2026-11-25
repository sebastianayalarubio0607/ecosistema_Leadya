<x-app-layout>
    <div class="mx-auto max-w-[1800px] space-y-6 p-4 text-white sm:p-6 [color-scheme:dark]">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <a href="{{ route('advertising.index', $context) }}" class="text-sm font-semibold text-violet-200 hover:text-white">Volver a {{ strtolower($resources[$resource]) }}</a>
                <h1 class="mt-1 text-3xl font-bold text-white">{{ $creating ? 'Crear' : 'Editar' }} · {{ $resources[$resource] }}</h1>
                <p class="mt-1 text-sm text-white/60">{{ $account->customer->name }} · {{ $account->platform === 'meta' ? 'Meta Ads' : 'Google Ads' }} · {{ $account->label }}</p>
            </div>
            @include('advertising.navigation')
        </header>

        @if($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200/10 bg-rose-500/5 p-4 text-sm text-rose-100">{{ $errors->first() }}</div>
        @endif

        <section class="space-y-5 rounded-2xl border border-white/10 bg-zinc-950/25 p-5 sm:p-6">
            @if(!$creating)
                <div class="rounded-xl border border-white/10 bg-slate-950/40 p-4 text-sm text-white/75">
                    <h2 class="font-bold text-white">{{ $row['name'] }} · {{ $row['id'] }}</h2>
                    <p class="mt-1">Envía únicamente los campos que quieres cambiar. Los campos vacíos se mantienen.</p>
                    <details class="mt-2">
                        <summary class="cursor-pointer font-semibold text-violet-200 hover:text-white">Ver configuración consultada</summary>
                        <pre class="mt-2 max-h-80 overflow-auto whitespace-pre-wrap rounded-xl border border-white/10 bg-slate-950/50 p-3 text-xs text-white/80">{{ json_encode($row['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </details>
                </div>
            @endif

            @if($resource === 'creative' && $account->platform === 'meta' && !$account->page)
                <p class="rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100">Para vincular una landing o un formulario, regresa y selecciona la página de Meta que aparecerá en el anuncio.</p>
            @elseif($resource === 'form')
                <p class="rounded-xl border border-white/10 bg-white/[.03] p-4 text-sm text-white/70">Página: {{ $account->page?->name }}. Después de crearlo, configura el mapeo de sus campos en Meta → Formularios para recibir leads.</p>
            @elseif($resource === 'ad' && $account->platform === 'meta')
                <p class="rounded-xl border border-white/10 bg-white/[.03] p-4 text-sm text-white/70">Para cambiar la landing, el formulario o el contenido, crea una creatividad en la cuenta y vincúlala a este anuncio por su ID.</p>
            @elseif($resource === 'asset-group')
                <p class="rounded-xl border border-white/10 bg-white/[.03] p-4 text-sm text-white/70">Incluye los recursos mínimos exigidos por Performance Max al crear el grupo. Usa los IDs de recursos de esta cuenta.</p>
            @endif

            <form action="{{ $creating ? route('advertising.store', $context) : route('advertising.update', ['id' => $row['id']] + $context) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
                @csrf
                @unless($creating) @method('PATCH') <input type="hidden" name="snapshot" value="{{ $snapshot }}"> @endunless
                <input type="hidden" name="operation_id" value="{{ \Illuminate\Support\Str::uuid() }}">

                @if($campaignForm)
                    @if($campaignForm['currency'])
                        <input type="hidden" name="campaign_currency_signature" value="{{ $campaignForm['currencySignature'] }}">
                        <p class="text-sm text-white/75">Moneda de la cuenta: <strong class="font-semibold text-white">{{ $campaignForm['currency']['code'] }}</strong></p>
                    @else
                        <p role="alert" class="rounded-xl border border-amber-200/10 bg-amber-500/5 p-4 text-sm text-amber-100">{{ $campaignForm['currencyWarning'] }}</p>
                    @endif
                    @include('advertising.campaign-fields', ['sections' => $campaignForm['sections']])
                @elseif($fields)
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach($fields as $field => [$label, $type])
                            @php($initial = $creating && $field === $parentField ? ($context['parent_id'] ?? null) : null)
                            <label class="block text-sm text-white/70">
                                {{ $label }}
                                @if(is_array($type))
                                    <select name="values[{{ $field }}]" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300">
                                        <option value="">Seleccionar</option>
                                        @foreach($type as $option)<option value="{{ $option }}" @selected(old('values.'.$field) === $option)>{{ $option }}</option>@endforeach
                                    </select>
                                @elseif($type === 'textarea')
                                    <textarea name="values[{{ $field }}]" rows="3" maxlength="8000" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300">{{ old('values.'.$field) }}</textarea>
                                @else
                                    <input name="values[{{ $field }}]" type="{{ $type === 'url' ? 'url' : 'text' }}" value="{{ old('values.'.$field, $initial) }}" class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300" maxlength="{{ $type === 'url' ? 2048 : 8000 }}">
                                @endif
                                @error('values.'.$field)<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                    </div>
                @endif

                @if($creating && in_array($resource, ['image', 'asset'], true))
                    <label class="block text-sm text-white/70">Cargar imagen (JPG, PNG o GIF, hasta 4 MB)
                        <input type="file" name="media" accept="image/jpeg,image/png,image/gif" class="mt-1 block w-full rounded-xl border border-white/10 bg-slate-900/60 p-2 text-sm text-white/80 file:me-3 file:rounded-lg file:border-0 file:bg-white/10 file:px-3 file:py-1 file:text-white hover:file:bg-white/15" @required($resource === 'image')>
                        @error('media')<span class="mt-1 block text-xs text-rose-200">{{ $message }}</span>@enderror
                    </label>
                @endif

                @unless($campaignForm)
                <details class="rounded-xl border border-white/10 bg-slate-950/40 p-4" @if(!$fields || old('advanced') || $errors->has('advanced')) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-violet-200 hover:text-white">Configuración avanzada (JSON)</summary>
                    <p class="mt-3 text-xs text-white/70">Usa los campos de la API para este recurso. El ejemplo es orientativo. Los campos completados arriba tienen prioridad.</p>
                    <label class="sr-only" for="advertising-native">Configuración avanzada</label>
                    <textarea id="advertising-native" name="advanced" rows="9" maxlength="950000" spellcheck="false" placeholder="{{ str_replace('CUENTA', $account->id, $editor->example($account->platform, $resource)) }}" class="mt-2 block w-full rounded-xl border-white/10 bg-slate-900/60 font-mono text-sm text-white placeholder:text-white/45 focus:border-violet-300 focus:ring-violet-300">{{ old('advanced') }}</textarea>
                    @error('advanced')<p class="mt-1 text-xs text-rose-200">{{ $message }}</p>@enderror
                    <details class="mt-3 text-xs text-white/75">
                        <summary class="cursor-pointer font-semibold">Campos disponibles</summary>
                        <p class="mt-2 break-words font-mono">{{ implode(', ', $advancedFields) }}</p>
                    </details>
                </details>
                @endunless

                <div class="flex flex-wrap items-center justify-end gap-3">
                    @if($creating && in_array($resource, ['campaign', 'group', 'ad', 'asset-group'], true))
                        <span class="text-xs text-white/60">El recurso se crea pausado y puede activarse después.</span>
                    @endif
                    @if(auth()->user()->hasPermission('leadsya.gestion_publicitaria.publicar'))
                        <button type="submit" @disabled($campaignForm && !$campaignForm['currency']) class="rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50">{{ $creating ? 'Enviar a la plataforma' : 'Enviar cambios' }}</button>
                    @else
                        <span class="text-sm text-white/65">Tu usuario requiere el permiso de publicar.</span>
                    @endif
                </div>
            </form>
        </section>

        <section class="space-y-2 rounded-2xl border border-white/10 bg-zinc-950/25 p-5">
            @include('advertising.external', [
                'resourceId' => $row['id'] ?? null,
                'externalOption' => $account->platform === 'meta' && $resource === 'creative' ? 'Las menciones de páginas se configuran en Meta Ads Manager' : null,
            ])
            <p class="text-xs text-white/60">La apertura quedará registrada y generará una alerta. El cambio se completa en la plataforma original.</p>
        </section>
    </div>
</x-app-layout>
