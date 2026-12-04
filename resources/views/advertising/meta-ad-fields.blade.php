<section class="space-y-4" aria-label="Editar anuncio" x-data="{ assetSearch: '' }" x-bind:data-editor-step="ad.key">
    <h2 class="text-xl font-semibold">Anuncio</h2>
    <div class="{{ $panel }}">
        <label class="{{ $fieldLabel }}">Nombre del anuncio
            <input x-model="ad.name" class="{{ $control }}" maxlength="120" autocomplete="off">
        </label>
    </div>
    <fieldset class="{{ $panel }}">
        <legend class="px-2 text-sm font-semibold text-violet-100">Identidad</legend>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="{{ $fieldLabel }}">Página de Facebook
                <select x-model="ad.page" x-bind:disabled="Boolean(inheritedPage({{ $groupExpression }}))" x-effect="if (inheritedPage({{ $groupExpression }})) ad.page = inheritedPage({{ $groupExpression }})" x-on:change="ad.instagram = ''; ad.form_id = ''" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach($lookup['pages'] as $id => $label)
                        <option value="{{ $id }}" title="{{ $label }}">{{ $label }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block break-words text-xs text-white/60" x-text="lookup.pages[ad.page] || @js($lookup['warnings']['pages'] ?? '')"></span>
            </label>
            <label class="{{ $fieldLabel }}" x-show="ad.format !== 'existing'">Cuenta de Instagram
                <select x-model="ad.instagram" class="{{ $control }}">
                    <option value="">Usar identidad de la página</option>
                    <template x-for="entry in Object.entries(lookup.instagram[ad.page] || {})" x-bind:key="entry[0]">
                        <option x-bind:value="entry[0]" x-text="entry[1]"></option>
                    </template>
                </select>
            </label>
        </div>
    </fieldset>
    <fieldset class="{{ $panel }}" data-meta-field="image images files">
        <legend class="px-2 text-sm font-semibold text-violet-100">Formato y contenido multimedia</legend>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="{{ $fieldLabel }}">Formato
                <select x-model="ad.format" class="{{ $control }}">
                    <option value="image">Una imagen</option>
                    <option value="video">Un video</option>
                    <option value="carousel" x-bind:disabled="adDestination({{ $groupExpression }}) !== 'WEBSITE'">Secuencia de imágenes (carrusel)</option>
                    <option value="existing" x-bind:disabled="['ON_AD','WHATSAPP','MESSENGER','INSTAGRAM_DIRECT'].includes(adDestination({{ $groupExpression }}))">Creatividad existente</option>
                </select>
            </label>
            <label class="{{ $fieldLabel }}" x-show="ad.format === 'existing'">Creatividad de la cuenta
                <select x-model="ad.creative_id" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach($lookup['creatives'] as $creative)
                        <option value="{{ $creative['id'] }}" title="{{ $creative['name'] }}">{{ $creative['name'] }} ({{ $creative['id'] }})</option>
                    @endforeach
                </select>
            </label>
            <label class="{{ $fieldLabel }}" x-show="ad.format === 'video'">Video de la cuenta
                <select x-model="ad.video" class="{{ $control }}">
                    <option value="">Seleccionar</option>
                    @foreach($lookup['videos'] as $video)
                        <option value="{{ $video['id'] }}" title="{{ $video['name'] }}">{{ $video['name'] }} ({{ $video['id'] }})</option>
                    @endforeach
                </select>
            </label>
            <div x-show="ad.format === 'image'">
                <label class="{{ $fieldLabel }}">Subir imagen (JPG o PNG)
                    <input type="file" accept="image/jpeg,image/png" x-on:change="if ($event.target.files.length) { setFile(ad.key, $event.target.files[0]); ad.image = ''; $event.target.value = '' }" class="{{ $control }} file:mr-3 file:rounded-l-lg file:border-0 file:bg-violet-500/20 file:px-3 file:py-2 file:text-violet-100">
                    <span class="mt-1 block text-xs text-white/60">Hasta 2 MB en imágenes adjuntas por envío.</span>
                </label>
                <div x-show="files[ad.key]" class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span class="break-all text-white/70" x-text="files[ad.key]?.name"></span>
                    <button type="button" x-on:click="setFile(ad.key, null)" class="font-semibold text-violet-200 hover:text-white">Quitar archivo</button>
                </div>
            </div>
        </div>
        <div class="mt-4" x-show="ad.format !== 'existing' && (ad.format !== 'image' || !files[ad.key])">
            <label class="{{ $fieldLabel }}">
                <span x-text="ad.format === 'video' ? 'Buscar imagen de portada' : 'Buscar imágenes de la cuenta'"></span>
                <input type="search" x-model.debounce.150ms="assetSearch" class="{{ $control }}" autocomplete="off">
            </label>
            @if($lookup['images'])
                <div class="mt-2 grid max-h-80 grid-cols-2 gap-2 overflow-auto sm:grid-cols-3 xl:grid-cols-4">
                    <template x-for="asset in lookup.images.filter((asset) => asset.name.toLowerCase().includes(assetSearch.trim().toLowerCase()))" x-bind:key="asset.id">
                        <button type="button" class="min-w-0 overflow-hidden rounded-lg border bg-slate-900/50 p-2 text-left hover:bg-white/10"
                            x-bind:class="(ad.format === 'carousel' ? ad.images.includes(asset.id) : ad.image === asset.id) ? 'border-violet-300 bg-violet-500/20' : 'border-white/10'"
                            x-bind:aria-pressed="ad.format === 'carousel' ? ad.images.includes(asset.id) : ad.image === asset.id"
                            x-on:click="if (ad.format !== 'carousel') { ad.image = ad.image === asset.id ? '' : asset.id } else if (ad.images.includes(asset.id)) { ad.images = ad.images.filter((id) => id !== asset.id) } else if (ad.images.length < 10) { ad.images.push(asset.id) }">
                            <template x-if="asset.url">
                                <img x-bind:src="asset.url" alt="" loading="lazy" class="mb-1 aspect-video w-full rounded bg-slate-950 object-contain" referrerpolicy="no-referrer">
                            </template>
                            <span class="block break-words text-xs text-white/80" x-text="asset.name"></span>
                        </button>
                    </template>
                </div>
                <p x-show="ad.format === 'carousel'" class="mt-2 text-xs text-white/65" x-text="ad.images.length + ' seleccionadas. Agrega entre 2 y 10 en el orden deseado.'"></p>
            @else
                <p class="mt-2 text-xs text-white/60">No hay imágenes disponibles en la biblioteca consultada.</p>
            @endif
        </div>
    </fieldset>
    <fieldset class="{{ $panel }}" x-show="ad.format !== 'existing'">
        <legend class="px-2 text-sm font-semibold text-violet-100">Destino y seguimiento</legend>
        <p class="mb-3 text-sm text-white/70" x-text="destinations[adDestination({{ $groupExpression }})] || 'Selecciona un conjunto para definir el destino.'"></p>
        <div class="grid gap-4 md:grid-cols-2" x-show="adDestination({{ $groupExpression }}) === 'WEBSITE'">
            <label class="{{ $fieldLabel }}">URL de la página de destino
                <input type="url" x-model="ad.url" placeholder="https://example.com" maxlength="2048" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}" x-show="ad.format !== 'video'">Enlace visible
                <input x-model="ad.display_url" maxlength="255" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}">Parámetros de URL
                <input x-model="ad.url_tags" placeholder="utm_source=meta&utm_medium=paid" maxlength="2048" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}">Dominio de conversión
                <input x-model="ad.conversion_domain" placeholder="example.com" maxlength="253" class="{{ $control }}">
            </label>
        </div>
        <label class="{{ $fieldLabel }}" x-show="adDestination({{ $groupExpression }}) === 'ON_AD'">Formulario instantáneo de la página
            <select x-model="ad.form_id" class="{{ $control }}">
                <option value="">Seleccionar</option>
                <template x-for="item in lookup.forms.filter((entry) => entry.page === ad.page)" x-bind:key="item.id">
                    <option x-bind:value="item.id" x-text="item.name"></option>
                </template>
            </select>
            <span class="mt-1 block break-words text-xs text-white/60" x-text="lookup.forms.find((entry) => entry.id === ad.form_id && entry.page === ad.page)?.name || 'Selecciona un formulario activo del cliente.'"></span>
        </label>
    </fieldset>
    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]" x-show="ad.format !== 'existing'">
        <fieldset class="{{ $panel }} space-y-4">
            <legend class="px-2 text-sm font-semibold text-violet-100">Texto y llamada a la acción</legend>
            <label class="{{ $fieldLabel }}">Texto principal
                <textarea x-model="ad.text" rows="4" maxlength="5000" class="{{ $control }}"></textarea>
            </label>
            <label class="{{ $fieldLabel }}">Título
                <input x-model="ad.title" maxlength="255" class="{{ $control }}">
            </label>
            <label class="{{ $fieldLabel }}">Descripción
                <textarea x-model="ad.description" rows="2" maxlength="500" class="{{ $control }}"></textarea>
            </label>
            <label class="{{ $fieldLabel }}" x-show="!['WHATSAPP','MESSENGER','INSTAGRAM_DIRECT'].includes(adDestination({{ $groupExpression }}))">Llamada a la acción
                <select x-model="ad.cta" class="{{ $control }}">
                    @foreach(\App\Services\Advertising\MetaComposition::CALLS as $key => $label)
                        <option value="{{ $key }}" x-bind:disabled="adDestination({{ $groupExpression }}) === 'ON_AD' && !formCalls.includes(@js($key))">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </fieldset>
        <section class="{{ $panel }} self-start" aria-label="Vista previa del borrador">
            <h3 class="text-sm font-semibold text-violet-100">Vista previa del borrador</h3>
            <div class="mt-3 space-y-2 rounded-lg border border-white/10 bg-slate-900/60 p-3 text-sm">
                <p class="break-words font-semibold" x-text="lookup.pages[ad.page] || 'Página de Facebook'"></p>
                <p x-show="ad.text" class="whitespace-pre-wrap break-words text-white/80" x-text="ad.text"></p>
                <template x-if="imageUrl(ad)">
                    <img x-bind:src="imageUrl(ad)" alt="Imagen del borrador" class="max-h-60 w-full rounded bg-slate-950 object-contain" referrerpolicy="no-referrer">
                </template>
                <p x-show="ad.title" class="break-words font-semibold" x-text="ad.title"></p>
                <p x-show="ad.description" class="whitespace-pre-wrap break-words text-white/70" x-text="ad.description"></p>
                <p x-show="ad.display_url || ad.url" class="break-all text-xs text-white/60" x-text="ad.display_url || ad.url"></p>
            </div>
        </section>
    </div>
</section>
