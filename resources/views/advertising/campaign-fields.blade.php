@php
    $initial = [];
    $selection = [];
    foreach ($sections as $fieldsInSection) {
        foreach ($fieldsInSection as $key => $field) {
            $value = $field['type'] === 'fixed' ? $field['default'] : old('campaign.'.$key, $campaignInitial[$key] ?? $field['default']);
            $initial[$key] = $field['type'] === 'multiple'
                ? array_values(array_filter((array) $value, 'is_string'))
                : (is_scalar($value) ? (string) $value : '');
            if (in_array($field['type'], ['select', 'multiple'], true)) {
                $selection[$key] = $initial[$key];
            }
        }
    }
    $control = 'mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white focus:border-violet-300 focus:ring-violet-300';
@endphp

<div class="space-y-5" x-data="{
    selection: @js($selection),
    visible(conditions) {
        return Object.entries(conditions).every(([field, allowed]) => [].concat(this.selection[field] || []).some((value) => allowed.includes(value)));
    },
    selectable(field, allowed) {
        return !allowed || allowed.includes(this.selection[field]);
    },
    selectedNames(field, options) {
        return [].concat(this.selection[field] || []).map((id) => options[id]).filter(Boolean).join(', ');
    },
    clearUnavailable(field, dependency, allowed, fallback) {
        const value = this.selection[field];
        if (value && !this.selectable(dependency, allowed[value])) this.selection[field] = fallback;
    }
}">
    @foreach($sections as $title => $sectionFields)
        <fieldset class="min-w-0 space-y-3 rounded-xl border border-white/10 bg-slate-950/40 p-4" x-show="@js(array_values(array_column($sectionFields, 'when'))).some((conditions) => visible(conditions))">
            <legend class="px-2 text-sm font-semibold text-violet-100">{{ $title }}</legend>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($sectionFields as $key => $field)
                    @php
                        $id = 'campaign-'.$key;
                        $path = 'campaign.'.$key;
                        $help = $field['help'] ?? ($field['type'] === 'multiple' ? 'Puedes seleccionar varios valores.' : null);
                        $error = $errors->first($path) ?: $errors->first($path.'.*');
                        $namedResource = in_array($key, ['countries', 'pixel_id', 'page_id', 'label_ids'], true);
                    @endphp
                    <div class="min-w-0" data-meta-field="{{ $key }}" x-show="visible(@js($field['when']))">
                        <label for="{{ $id }}" class="block text-sm text-white/75">
                            {{ $field['label'] }} @if($field['required'])<span class="text-violet-200" aria-hidden="true">*</span>@endif
                        </label>
                        @if($field['type'] === 'fixed')
                            <select id="{{ $id }}" class="{{ $control }} disabled:opacity-75" disabled>
                                <option selected>{{ $field['options'][$initial[$key]] }}</option>
                            </select>
                        @elseif(in_array($field['type'], ['select', 'multiple'], true))
                            <select id="{{ $id }}" name="campaign[{{ $key }}]{{ $field['type'] === 'multiple' ? '[]' : '' }}"
                                class="{{ $control }} disabled:opacity-60" x-model="selection[@js($key)]"
                                @disabled($field['options'] === []) x-bind:disabled="@js($field['options'] === []) || !visible(@js($field['when']))"
                                @if($field['required']) x-bind:required="visible(@js($field['when']))" @endif
                                @if($field['type'] === 'multiple') multiple size="5" @endif
                                @if($field['filter']) x-effect="clearUnavailable(@js($key), @js($field['filter'][0]), @js($field['filter'][1]), @js($field['default'] ?? ''))" @endif
                                @if($help || $error) aria-describedby="{{ $id }}-description" @endif
                                @if($error) aria-invalid="true" @endif>
                                @if($field['options'] === [])
                                    <option value="" disabled>Sin opciones disponibles</option>
                                @elseif($field['type'] !== 'multiple')
                                    <option value="">Seleccionar</option>
                                @endif
                                @foreach($field['options'] as $option => $label)
                                    @php($allowed = $field['filter'][1][$option] ?? null)
                                    <option value="{{ $option }}" title="{{ $label }}" @selected(in_array((string) $option, (array) $initial[$key], true))
                                        @if($allowed) x-bind:hidden="!selectable(@js($field['filter'][0]), @js($allowed))" x-bind:disabled="!selectable(@js($field['filter'][0]), @js($allowed))" @endif>{{ $label }}</option>
                                @endforeach
                            </select>
                            @if($namedResource && $field['options'] !== [])
                                <p class="mt-1 break-words text-xs text-white/75" x-show="selection[@js($key)]?.length" x-text="selectedNames(@js($key), @js($field['options']))"></p>
                            @endif
                        @elseif($field['type'] === 'money')
                            @include('advertising.money-input', [
                                'currency' => $campaignForm['currency'], 'value' => $initial[$key], 'name' => 'campaign['.$key.']',
                                'disabledWhen' => $campaignForm['currency'] ? '!visible('.\Illuminate\Support\Js::from($field['when']).')' : null,
                                'requiredWhen' => $field['required'] ? 'visible('.\Illuminate\Support\Js::from($field['when']).')' : null,
                                'description' => $help || $error ? $id.'-description' : null, 'invalid' => (bool) $error,
                            ])
                        @else
                            <input id="{{ $id }}" name="campaign[{{ $key }}]" value="{{ $initial[$key] }}" class="{{ $control }}"
                                type="{{ in_array($field['type'], ['url', 'date', 'datetime-local'], true) ? $field['type'] : 'text' }}"
                                x-bind:disabled="!visible(@js($field['when']))"
                                @if($field['required']) x-bind:required="visible(@js($field['when']))" @endif
                                @if(in_array($field['type'], ['money', 'percent'], true)) inputmode="decimal" @endif
                                @if($field['type'] === 'id') inputmode="numeric" @endif
                                @if($help || $error) aria-describedby="{{ $id }}-description" @endif
                                @if($error) aria-invalid="true" @endif>
                        @endif
                        @if($help || $error)
                            <div id="{{ $id }}-description" class="mt-1 text-xs">
                                @if($help)<p class="text-white/60">{{ $help }}</p>@endif
                                @if($error)<p class="text-rose-200">{{ $error }}</p>@endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </fieldset>
    @endforeach
</div>
