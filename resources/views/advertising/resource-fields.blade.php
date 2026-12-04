@php
    $control = 'mt-1 block w-full min-w-0 rounded-xl border-white/10 bg-slate-900/65 text-sm text-white focus:border-violet-300 focus:ring-violet-300';
    $fieldLabel = 'block min-w-0 text-sm text-white/75';
    $quiet = 'rounded-lg border border-white/10 px-3 py-2 text-sm font-semibold text-white/85 hover:bg-white/10 disabled:opacity-40';
    $special = $account->platform === 'meta' && $resource === 'campaign';
    $specialCategories = $special ? array_diff($row['data']['special_ad_categories'] ?? [], ['NONE']) : [];
    $sections = $editor->sections($fields);
@endphp

@if(!$currency && $editor->hasMoneyFields($fields))
    <p role="alert" class="rounded-xl border border-amber-300/30 bg-amber-950/50 p-3 text-sm text-amber-100">No se pudo consultar la moneda de la cuenta. Recarga el formulario para editar los importes.</p>
@endif

@foreach($sections as $section => $sectionFields)
    <fieldset class="min-w-0 rounded-xl border border-white/10 bg-slate-950/40 p-4">
        <legend class="px-2 text-sm font-semibold text-violet-100">{{ $section }}</legend>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @if($special && $section === 'Configuración general')
                <label class="{{ $fieldLabel }}">Categorías de anuncios especiales
                    <select disabled class="{{ $control }} disabled:opacity-75">
                        <option selected>{{ $editor::specialCategories($row['data'] ?? []) }}</option>
                    </select>
                    @if($specialCategories)
                        <span class="mt-1 block text-xs text-amber-100">La campaña conserva su categoría. Los cambios de categoría se hacen en Meta Ads Manager.</span>
                    @endif
                </label>
            @endif
            @foreach($sectionFields as $field => [$label, $type])
                @php
                    $id = 'resource-'.$field;
                    $error = $errors->first('values.'.$field);
                    $value = old('values.'.$field, $initial[$field] ?? ($creating && $field === $parentField ? ($context['parent_id'] ?? '') : ''));
                    $value = is_scalar($value) ? (string) $value : '';
                    $options = is_array($type) ? (array_is_list($type) ? array_combine($type, $type) : $type) : null;
                    if ($type === 'boolean') {
                        $options = ['1' => 'Sí', '0' => 'No'];
                    }
                @endphp
                <div class="min-w-0">
                    <label for="{{ $id }}" class="{{ $fieldLabel }}">{{ $label }}</label>
                    @if($options !== null)
                        <select id="{{ $id }}" name="values[{{ $field }}]" class="{{ $control }}" @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                            <option value="" @selected($value === '')>{{ $creating ? 'Seleccionar' : 'Mantener valor actual' }}</option>
                            @if($value !== '' && !array_key_exists($value, $options) && $value === ($initial[$field] ?? null))
                                <option value="{{ $value }}" selected>{{ $value }}</option>
                            @endif
                            @foreach($options as $option => $name)
                                <option value="{{ $option }}" @selected($value === (string) $option)>{{ $name }}</option>
                            @endforeach
                        </select>
                    @elseif($editor->isMoney($type))
                        @include('advertising.money-input', [
                            'name' => 'values['.$field.']', 'description' => $error ? $id.'-error' : null, 'invalid' => (bool) $error,
                        ])
                    @elseif(in_array($type, ['textarea', 'urls'], true))
                        <textarea id="{{ $id }}" name="values[{{ $field }}]" rows="3" maxlength="8000" class="{{ $control }}"
                            @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ $value }}</textarea>
                    @else
                        <input id="{{ $id }}" name="values[{{ $field }}]" type="{{ match ($type) { 'url' => 'url', 'meta-date' => 'datetime-local', 'integer', 'age', 'number' => 'number', default => 'text' } }}"
                            value="{{ $value }}" class="{{ $control }}" maxlength="{{ $type === 'url' ? 2048 : 8000 }}"
                            @if($type === 'age') min="18" max="65" @elseif($type === 'integer') min="0" @elseif($type === 'number') min="0" step="any" @endif
                            @if(str_starts_with($type, 'reference:')) inputmode="numeric" @endif
                            @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                    @endif
                    @if($error)<p id="{{ $id }}-error" class="mt-1 text-xs text-rose-200">{{ $error }}</p>@endif
                </div>
            @endforeach
        </div>
    </fieldset>
@endforeach

@if($geo !== null)
    <fieldset id="advertising-geo" class="min-w-0 scroll-mt-24 rounded-xl border border-white/10 bg-slate-950/40 p-4">
        <legend class="px-2 text-sm font-semibold text-violet-100">Lugares del público</legend>
        @php
            $geoEdited = (bool) old('geo.edited');
            $geo = $geoEdited ? ['countries' => old('geo.countries', []), 'locations' => old('geo.locations', [])] : $geo;
        @endphp
        @include('advertising.meta-locations', [
            'countries' => \App\Services\Advertising\MetaLocations::countries(),
            'geoOtherInclusions' => \App\Services\Advertising\MetaLocations::otherInclusions($row['data']['targeting'] ?? []),
        ])
    </fieldset>
@endif
