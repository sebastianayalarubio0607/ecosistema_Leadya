<section class="space-y-4" aria-label="Editar conjunto de anuncios" x-bind:data-editor-step="group.key">
    <h2 class="text-xl font-semibold">Conjunto de anuncios</h2>
    <div class="{{ $panel }}">
        <label class="{{ $fieldLabel }}">Nombre del conjunto
            <input x-model="group.name" class="{{ $control }}" maxlength="120" autocomplete="off">
        </label>
    </div>
    <fieldset class="{{ $panel }}">
        <legend class="px-2 text-sm font-semibold text-violet-100">Conversión</legend>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="{{ $fieldLabel }}">Ubicación de la conversión
                <select x-model="group.destination" x-on:change="group.goal = ''" x-effect="if (!groupGoals(group.destination).length) { group.destination = groupDestinations()[0]?.[0] || ''; group.goal = '' } else if (!groupGoals(group.destination).includes(group.goal)) { group.goal = '' }" class="{{ $control }}">
                    <template x-for="option in groupDestinations()" x-bind:key="option[0]">
                        <option x-bind:value="option[0]" x-text="option[1]"></option>
                    </template>
                </select>
            </label>
            <label class="{{ $fieldLabel }}">Objetivo de rendimiento
                <select x-model="group.goal" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    <template x-for="goal in groupGoals(group.destination)" x-bind:key="goal">
                        <option x-bind:value="goal" x-text="goals[goal]"></option>
                    </template>
                </select>
            </label>
            <label class="{{ $fieldLabel }}" x-show="group.destination === 'WEBSITE' || group.goal === 'QUALITY_LEAD'">Conjunto de datos
                <select x-model="group.pixel" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach($lookup['pixels'] as $id => $label)
                        <option value="{{ $id }}" title="{{ $label }}">{{ $label }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block break-words text-xs text-white/60" x-text="lookup.pixels[group.pixel] || @js($lookup['warnings']['pixels'] ?? '')"></span>
            </label>
            <label class="{{ $fieldLabel }}" x-show="(group.destination === 'WEBSITE' && (group.pixel || ['OFFSITE_CONVERSIONS','VALUE'].includes(group.goal))) || (group.destination === 'APP' && group.goal === 'OFFSITE_CONVERSIONS')">Evento de conversión
                <select x-model="group.event" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach(\App\Services\Advertising\MetaComposition::EVENTS as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="{{ $fieldLabel }}">Página de Facebook
                <select x-model="group.page" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach($lookup['pages'] as $id => $label)
                        <option value="{{ $id }}" title="{{ $label }}">{{ $label }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block break-words text-xs text-white/60" x-text="lookup.pages[group.page] || @js($lookup['warnings']['pages'] ?? '')"></span>
            </label>
            <label class="{{ $fieldLabel }}" x-show="group.destination === 'WHATSAPP'">Número de WhatsApp
                <select x-model="group.phone" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach($lookup['phones'] as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="{{ $fieldLabel }}" x-show="group.destination === 'APP'">ID de la aplicación
                <input x-model="group.app_id" inputmode="numeric" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}" x-show="group.destination === 'APP'">URL de la aplicación en la tienda
                <input type="url" x-model="group.store_url" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}" data-meta-field="bid_cap">Objetivo de costo por resultado
                @include('advertising.money-input', ['model' => 'group.bid_cap'])
            </label>
        </div>
    </fieldset>
    <fieldset class="{{ $panel }}">
        <legend class="px-2 text-sm font-semibold text-violet-100">Presupuesto y calendario</legend>
        <p class="mb-3 text-sm text-white/65" x-show="usesCampaignBudget">Este conjunto utilizará el presupuesto de la campaña.</p>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="{{ $fieldLabel }}" x-show="!usesCampaignBudget">Tipo de presupuesto
                <select x-model="group.budget_type" class="{{ $control }}">
                    <option value="daily">Presupuesto diario</option>
                    <option value="total">Presupuesto total</option>
                </select>
            </label>
            <label class="{{ $fieldLabel }}" x-show="!usesCampaignBudget" data-meta-field="budget">Importe del presupuesto
                @include('advertising.money-input', ['model' => 'group.budget'])
            </label>
            <label class="{{ $fieldLabel }}">Inicio
                <input type="datetime-local" x-model="group.start" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}">Finalización
                <input type="datetime-local" x-model="group.end" class="{{ $control }}">
            </label>
        </div>
        <p class="mt-2 text-xs text-white/60">Zona horaria {{ config('app.timezone') }}</p>
    </fieldset>
    <fieldset class="{{ $panel }}">
        <legend class="px-2 text-sm font-semibold text-violet-100">Público</legend>
        <div class="grid gap-4 md:grid-cols-2">
            @include('advertising.meta-locations', ['locationModel' => 'group', 'countries' => $lookup['countries']])
            <div class="space-y-4">
                <label class="{{ $fieldLabel }}">Configuración del público
                    <select x-model="group.audience_mode" class="{{ $control }}">
                        <option value="automatic">Público Advantage+</option>
                        <option value="manual">Público manual</option>
                    </select>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    @foreach(['age_min' => 'Edad mínima', 'age_max' => 'Edad máxima'] as $key => $label)
                        <label class="{{ $fieldLabel }}">{{ $label }}
                            <select x-model="group.{{ $key }}" class="{{ $control }}">
                                <option value="">Predeterminada</option>
                                @for($age = 18; $age <= 65; $age++)
                                    <option value="{{ $age }}">{{ $age === 65 ? '65+' : $age }}</option>
                                @endfor
                            </select>
                        </label>
                    @endforeach
                </div>
                <label class="{{ $fieldLabel }}">Sexo
                    <select x-model="group.gender" class="{{ $control }}">
                        <option value="all">Todos</option><option value="1">Hombres</option><option value="2">Mujeres</option>
                    </select>
                </label>
            </div>
        </div>
        @if($lookup['audiences'])
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach(['audiences' => 'Públicos personalizados incluidos', 'excluded_audiences' => 'Públicos personalizados excluidos'] as $field => $title)
                    <label class="{{ $fieldLabel }}">{{ $title }}
                        <select x-model="group.{{ $field }}" multiple size="4" class="{{ $control }}">
                            @foreach($lookup['audiences'] as $id => $name)
                                <option value="{{ $id }}" title="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="mt-1 block break-words text-xs text-white/70" x-text="group.{{ $field }}.map((id) => lookup.audiences[id]).join(', ')"></span>
                    </label>
                @endforeach
            </div>
        @elseif(isset($lookup['warnings']['audiences']))
            <p class="mt-3 text-xs text-white/60">{{ $lookup['warnings']['audiences'] }}</p>
        @endif
    </fieldset>
    <fieldset class="{{ $panel }}">
        <legend class="px-2 text-sm font-semibold text-violet-100">Ubicaciones</legend>
        <label class="{{ $fieldLabel }} max-w-md">Selección de ubicaciones
            <select x-model="group.placement_mode" class="{{ $control }}">
                <option value="automatic">Automáticas (Advantage+)</option>
                <option value="manual">Manuales</option>
            </select>
        </label>
        <div class="mt-4 grid gap-4 sm:grid-cols-2" x-show="group.placement_mode === 'manual'">
            <div class="space-y-2" data-meta-field="placements">
                <p class="text-sm font-semibold">Plataformas</p>
                @foreach(\App\Services\Advertising\MetaComposition::PLATFORMS as $key => $label)
                    <label class="flex items-center gap-2 text-sm text-white/80">
                        <input type="checkbox" value="{{ $key }}" x-model="group.placements" class="rounded border-white/20 bg-slate-900 text-violet-600 focus:ring-violet-300">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            <div class="space-y-2" data-meta-field="devices">
                <p class="text-sm font-semibold">Dispositivos</p>
                @foreach(['mobile' => 'Móviles', 'desktop' => 'Computadores'] as $key => $label)
                    <label class="flex items-center gap-2 text-sm text-white/80">
                        <input type="checkbox" value="{{ $key }}" x-model="group.devices" class="rounded border-white/20 bg-slate-900 text-violet-600 focus:ring-violet-300">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
        </div>
    </fieldset>
</section>
