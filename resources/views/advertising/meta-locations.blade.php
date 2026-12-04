<div class="min-w-0 space-y-3" data-meta-field="countries locations"
    x-data="advertisingLocations(@js($countries), {{ $locationModel ?? \Illuminate\Support\Js::from($geo) }}, {{ \App\Services\Advertising\MetaLocations::LIMIT }}, @js(config('advertising.map_tiles')), @js($geoEdited ?? false))">
    <label class="{{ $fieldLabel }}">Buscar países
        <input type="search" x-model.debounce.150ms="search" class="{{ $control }}" placeholder="Nombre o código del país" autocomplete="off">
    </label>
    <ul aria-label="Países" class="max-h-36 space-y-2 overflow-auto rounded-lg border border-white/10 bg-slate-900/60 p-3">
        <template x-for="[code, label] in matchingCountries" x-bind:key="code">
            <li>
                <label class="flex items-start gap-2 text-sm text-white/85">
                    <input type="checkbox" x-model="location.countries" x-bind:value="code" x-on:change="dirty = true" class="mt-0.5 rounded border-white/20 bg-slate-900 text-violet-600 focus:ring-violet-300">
                    <span class="break-words" x-text="label"></span>
                </label>
            </li>
        </template>
        <li x-show="!matchingCountries.length" class="text-sm text-white/65">No se encontraron países.</li>
    </ul>
    <p class="break-words text-xs text-white/75" x-show="selectedCountries" x-text="selectedCountries"></p>
    @if(!empty($geoOtherInclusions))
        <fieldset class="rounded-xl border border-white/10 bg-slate-950/35 p-3">
            <legend class="px-1 text-sm font-semibold text-white">Ubicaciones incluidas desde Meta</legend>
            <div class="max-h-48 space-y-2 overflow-auto">
                @foreach($geoOtherInclusions as $key => $label)
                    <label class="flex items-start gap-2 text-sm text-white/85">
                        <input type="checkbox" name="geo[remove][]" value="{{ $key }}" @checked(in_array($key, (array) old('geo.remove', []), true))
                            x-on:change="dirty = true" class="mt-0.5 rounded border-white/20 bg-slate-900 text-violet-600 focus:ring-violet-300">
                        <span class="break-words">Quitar {{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif
    <div class="rounded-xl border border-white/10 bg-slate-950/35 p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold text-white">Marcadores con radio</h3>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="{{ $quiet }}" x-on:click="manual = !manual" x-bind:aria-expanded="manual">Ingresar coordenadas</button>
                <button type="button" class="{{ $quiet }}" x-on:click="toggleMap()" x-bind:aria-expanded="opened" x-bind:disabled="loading" x-text="opened ? 'Ocultar mapa' : 'Mostrar mapa'"></button>
            </div>
        </div>
        <div x-show="selectedCountries && pins.length" x-cloak class="mt-3 flex flex-wrap items-center gap-2 rounded-lg border border-amber-300/25 bg-amber-500/10 p-2 text-xs text-amber-100">
            <p class="flex-1">Un país completo puede entrar en conflicto con los marcadores dentro de él. Para anunciar solo en los radios, quita los países seleccionados.</p>
            <button type="button" class="{{ $quiet }}" x-on:click="location.countries = []; dirty = true">Quitar países seleccionados</button>
        </div>
        <div class="mt-3" x-show="opened" x-cloak>
            <div class="relative isolate overflow-hidden rounded-lg border border-white/10 bg-slate-800">
                <div x-ref="locationMap" class="h-64 w-full sm:h-80" x-bind:class="placing && '!cursor-crosshair'" aria-label="Mapa para ubicar marcadores"></div>
                <p x-show="loading" role="status" class="absolute inset-x-0 top-3 z-[999] mx-auto w-fit rounded-md bg-slate-950 px-3 py-2 text-xs text-white">Cargando mapa…</p>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button type="button" class="{{ $quiet }}" x-on:click="placing = !placing" x-bind:aria-pressed="placing" x-bind:disabled="!mapReady || pins.length >= {{ \App\Services\Advertising\MetaLocations::LIMIT }}" x-text="placing ? 'Cancelar marcador' : 'Fijar marcador'"></button>
                <p class="text-xs text-white/75" x-show="placing" role="status">Haz clic en el mapa para ubicar el marcador.</p>
                <p class="text-xs text-amber-200" x-show="mapError" x-text="mapError" role="status"></p>
            </div>
        </div>
        <div class="mt-3" x-show="manual" x-cloak>
            <div class="grid items-end gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <label class="{{ $fieldLabel }}">Latitud
                    <input type="text" inputmode="decimal" x-model="latitude" placeholder="4,7110" class="{{ $control }}" x-on:keydown.enter.prevent="addCoordinates()">
                </label>
                <label class="{{ $fieldLabel }}">Longitud
                    <input type="text" inputmode="decimal" x-model="longitude" placeholder="-74,0721" class="{{ $control }}" x-on:keydown.enter.prevent="addCoordinates()">
                </label>
                <button type="button" x-on:click="addCoordinates()" x-bind:disabled="pins.length >= {{ \App\Services\Advertising\MetaLocations::LIMIT }}" class="{{ $quiet }}">Agregar marcador</button>
            </div>
            <p x-show="coordinateError" role="alert" x-text="coordinateError" class="mt-2 text-xs text-rose-200"></p>
        </div>
        <p class="mt-2 text-xs text-amber-200" x-show="pins.length >= {{ \App\Services\Advertising\MetaLocations::LIMIT }}">Alcanzaste el límite de marcadores por conjunto.</p>
        <ul class="mt-3 space-y-2" aria-label="Marcadores agregados">
            <template x-for="(pin, index) in pins" x-bind:key="pinKey(pin)">
                <li class="flex flex-wrap items-center gap-3 rounded-lg border border-white/10 bg-white/[.04] p-2">
                    <button type="button" x-on:click="focusPin(pin)" class="me-auto break-words text-left text-sm font-semibold text-violet-100" x-text="'Marcador ' + (index + 1) + ' · ' + pin.latitude + ', ' + pin.longitude"></button>
                    <label class="flex items-center gap-2 text-xs text-white/75">
                        <span>Radio</span>
                        <input type="range" min="1" step="1" x-bind:max="maxRadius(pin)" x-bind:value="pin.radius" x-on:input="setRadius(pin, $event.target.value)" class="w-20 accent-violet-400">
                        <input type="number" min="1" step="any" x-bind:max="maxRadius(pin)" x-bind:value="pin.radius" x-bind:aria-label="'Radio del marcador ' + (index + 1)" x-on:change="setRadius(pin, $event.target.value); $event.target.value = pin.radius" class="w-20 rounded-lg border-white/10 bg-slate-900/65 px-2 py-1 text-sm text-white">
                        <span x-text="pin.distance_unit === 'mile' ? 'mi' : 'km'"></span>
                    </label>
                    <button type="button" x-on:click="removePin(index)" class="px-2 py-1 text-xs font-semibold text-rose-200 hover:text-white">Quitar</button>
                    @if(!isset($locationModel))
                        @foreach(['latitude', 'longitude', 'radius', 'distance_unit'] as $property)
                            <input type="hidden" x-bind:name="'geo[locations][' + index + '][{{ $property }}]'" x-bind:value="pin.{{ $property }}" x-bind:disabled="!dirty">
                        @endforeach
                    @endif
                </li>
            </template>
        </ul>
    </div>
    @if(!isset($locationModel))
        <input type="hidden" name="geo[edited]" value="1" x-bind:disabled="!dirty" disabled>
        <template x-for="code in location.countries" x-bind:key="code">
            <input type="hidden" name="geo[countries][]" x-bind:value="code" x-bind:disabled="!dirty">
        </template>
        @if($errors->has('geo') || $errors->first('geo.*'))
            <p class="text-sm text-rose-200" role="alert">{{ $errors->first('geo') ?: $errors->first('geo.*') }}</p>
        @endif
    @endif
</div>
