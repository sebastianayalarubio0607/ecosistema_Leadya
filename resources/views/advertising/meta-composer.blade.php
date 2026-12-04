<x-app-layout>
    @include('advertising.meta-composer-script')
    @php
        $labels = ['campaign' => 'Campaña', 'group' => 'Conjunto de anuncios', 'ad' => 'Anuncio'];
        $config = [
            'resource' => $resource, 'source' => $source ? ['id' => $source['id'], 'name' => $source['name']] : null,
            'parentId' => $parentId, 'parents' => $parents, 'labels' => $labels, 'lookup' => $lookup,
            'maxGroups' => !empty($continuation) && $resource === 'group' ? 1 : \App\Services\Advertising\MetaComposition::MAX_GROUPS,
            'maxAds' => !empty($continuation) && $resource === 'ad' ? 1 : \App\Services\Advertising\MetaComposition::MAX_ADS,
            'destinations' => \App\Services\Advertising\MetaComposition::DESTINATIONS, 'goals' => \App\Services\Advertising\MetaComposition::GOALS,
            'destinationGoals' => \App\Services\Advertising\MetaComposition::destinationGoals(),
            'objectiveGoals' => \App\Services\Advertising\MetaComposition::objectiveGoals(),
            'formCalls' => \App\Services\Advertising\MetaComposition::FORM_CALLS, 'signature' => $campaignForm['currencySignature'] ?? null,
            'reviewUrl' => route('advertising.meta-review', $reviewContext), 'confirmUrl' => route('advertising.meta-confirm', $reviewContext), 'csrf' => csrf_token(),
            'draft' => $draft, 'uploads' => $uploads, 'previousError' => $previousError, 'previousMessage' => $retry?->message,
            'reviewOnOpen' => $reviewOnOpen ?? false,
        ];
        $control = 'mt-1 block w-full min-w-0 rounded-xl border-white/10 bg-slate-900/65 text-sm text-white focus:border-violet-300 focus:ring-violet-300 disabled:opacity-60';
        $fieldLabel = 'block min-w-0 text-sm text-white/75';
        $panel = 'min-w-0 rounded-xl border border-white/10 bg-slate-950/40 p-4';
        $quiet = 'rounded-lg border border-white/10 px-3 py-2 text-sm font-semibold text-white/85 hover:bg-white/10 disabled:opacity-40';
        $primary = 'rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-500 disabled:opacity-50';
        $currency = $lookup['currency'] ?? null;
    @endphp
    <div class="meta-composer mx-auto max-w-[1600px] space-y-5 p-4 text-white sm:p-6 [color-scheme:dark]"
        x-data="metaAdvertisingComposer(@js($config))" x-effect="scheduleCorrections($el, active, issues)"
        x-on:change="if (Object.keys(issues).length) scheduleCorrections($el, active, issues)">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('advertising.index', $returnContext) }}" class="text-sm font-semibold text-violet-200 hover:text-white">← Gestión publicitaria</a>
                <h1 class="mt-1 text-3xl font-bold">{{ $retry ? 'Corregir' : ($source ? 'Duplicar' : 'Crear') }} {{ mb_strtolower($labels[$resource]) }} en Meta</h1>
                <p class="mt-2 break-words text-sm text-white/65">{{ $account->customer->name }} · {{ $account->label }} @if($currency) · {{ $currency['code'] }} @endif</p>
            </div>
            @if(!$error)
                <button type="button" class="{{ $primary }}" x-on:click="review()" x-bind:disabled="loading || {{ !$source && !$currency ? 'true' : 'false' }}" x-text="loading ? 'Verificando…' : 'Revisar configuración'"></button>
            @endif
        </header>

        @if($retry)
            @include('advertising.operation-error', ['record' => $retry, 'failure' => $previousError])
            @if(!empty($continuation))
                <p class="rounded-xl border border-violet-300/25 bg-violet-500/10 p-3 text-sm text-violet-100">Este reintento se enviará al recurso padre ya confirmado en Meta.</p>
            @endif
            @if($legacy)
                <p class="rounded-xl border border-amber-300/20 bg-amber-500/10 p-3 text-sm text-amber-100">Se recuperó la información disponible en la bitácora. Revisa las selecciones y vuelve a adjuntar cualquier archivo local antes de confirmar.</p>
            @endif
        @endif
        <p role="alert" tabindex="-1" x-ref="error" x-show="error" x-cloak class="rounded-xl border border-rose-300/25 bg-rose-500/10 p-4 text-sm text-rose-100" x-text="error"></p>
        @if($errors->any())
            <p role="alert" class="rounded-xl border border-rose-300/25 bg-rose-500/10 p-4 text-sm text-rose-100">{{ $errors->first() }}</p>
        @endif
        @if($error || (!$source && !$currency))
            <p role="alert" class="rounded-xl border border-rose-300/25 bg-rose-500/10 p-4 text-sm text-rose-100">{{ $error ?? ($lookup['warnings']['currency'] ?? 'La moneda de la cuenta no está disponible.') }}</p>
        @endif
        @if(!$error && $source)
            <section class="{{ $panel }} space-y-4" data-editor-step="context">
                <h2 class="break-words text-lg font-semibold">{{ $source['name'] }}</h2>
                @if($resource === 'campaign')
                    <label class="{{ $fieldLabel }} max-w-md">Categorías de anuncios especiales
                        <select disabled class="{{ $control }}">
                            <option selected>{{ \App\Services\Advertising\AdvertisingEditor::specialCategories($source['data']) }}</option>
                        </select>
                    </label>
                @endif
                <label class="{{ $fieldLabel }} max-w-md" data-meta-field="suffix">Sufijo para los nombres
                    <input x-model="suffix" maxlength="30" class="{{ $control }}">
                </label>
                @if($resource !== 'ad')
                    <label class="flex items-center gap-2 text-sm text-white/85" data-meta-field="children">
                        <input type="checkbox" x-model="includeChildren" class="rounded border-white/20 bg-slate-900 text-violet-600 focus:ring-violet-300">
                        {{ $resource === 'campaign' ? 'Incluir conjuntos y anuncios' : 'Incluir anuncios' }}
                    </label>
                @endif
            </section>
        @elseif(!$error && $currency)
            @if($resource !== 'campaign')
                <div class="{{ $panel }}" data-editor-step="context">
                    <label class="{{ $fieldLabel }} max-w-2xl" data-meta-field="parent">
                        {{ $resource === 'group' ? 'Campaña de destino' : 'Conjunto de anuncios de destino' }}
                        <select x-model="parentId" class="{{ $control }}" @disabled(!empty($continuation))>
                            <option value="">Seleccionar</option>
                            @foreach($parents as $parent)
                                <option value="{{ $parent['id'] }}">{{ $parent['name'] }} ({{ $parent['id'] }})</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="mt-2 text-xs text-white/60">Para elegir otro recurso, búscalo por ID en Gestión publicitaria y abre sus recursos asociados.</p>
                </div>
            @endif
            <div class="grid gap-5 lg:grid-cols-[minmax(250px,320px)_minmax(0,1fr)]">
                <aside aria-label="Estructura de Meta" class="{{ $panel }} self-start" data-editor-step="context" data-meta-field="groups ads">
                    <h2 class="mb-3 text-sm font-semibold text-violet-100">Estructura</h2>
                    @if($resource === 'campaign')
                        <button type="button" x-on:click="select('campaign')" x-bind:data-meta-step-issue="issues.campaign ? '' : null" x-bind:aria-current="active === 'campaign' ? 'step' : null" x-bind:class="active === 'campaign' ? 'bg-violet-500/20 text-violet-100' : 'hover:bg-white/10'" class="mb-3 w-full break-words rounded-lg px-3 py-2 text-left text-sm font-semibold">
                            <span class="block text-xs text-white/60">Campaña</span>
                            <span x-text="campaign.name || 'Nueva campaña'"></span>
                        </button>
                    @endif
                    @if($resource !== 'ad')
                        <div class="space-y-3">
                            <template x-for="(group, index) in groups" x-bind:key="group.key">
                                <section class="min-w-0 rounded-lg border border-white/10 bg-white/[.03] p-2">
                                    <button type="button" x-on:click="select(group.key)" x-bind:data-meta-step-issue="issues[group.key] ? '' : null" x-bind:aria-current="active === group.key ? 'step' : null" x-bind:class="active === group.key ? 'bg-violet-500/20 text-violet-100' : 'hover:bg-white/10'" class="w-full break-words rounded-lg px-2 py-1.5 text-left text-sm font-semibold" x-text="group.name || 'Conjunto ' + (index + 1)"></button>
                                    <div class="my-1 flex flex-wrap gap-3 px-2 text-xs">
                                        <button type="button" class="text-violet-200 hover:text-white disabled:opacity-40" x-on:click="duplicateGroup(group)" x-bind:disabled="groups.length >= maxGroups || totalAds + group.ads.length > maxAds">Duplicar conjunto</button>
                                        <button type="button" class="text-white/60 hover:text-white" x-on:click="removeGroup(group)">Quitar</button>
                                    </div>
                                    <div class="mt-2 space-y-1 border-l border-violet-200/25 pl-2">
                                        <p class="mx-2 rounded-md border border-amber-300/50 bg-amber-950/60 px-2 py-1 text-xs font-semibold text-amber-100"
                                            x-show="issues[group.key]?.ads" x-text="issues[group.key]?.ads"></p>
                                        <template x-for="(ad, adIndex) in group.ads" x-bind:key="ad.key">
                                            <div class="min-w-0">
                                                <button type="button" x-on:click="select(ad.key)" x-bind:data-meta-step-issue="issues[ad.key] ? '' : null" x-bind:aria-current="active === ad.key ? 'step' : null" x-bind:class="active === ad.key ? 'bg-violet-500/20 text-violet-100' : 'hover:bg-white/10'" class="w-full break-words rounded-lg px-2 py-1.5 text-left text-sm" x-text="ad.name || 'Anuncio ' + (adIndex + 1)"></button>
                                                <div class="flex flex-wrap gap-3 px-2 pb-1 text-xs">
                                                    <button type="button" class="text-violet-200 hover:text-white disabled:opacity-40" x-on:click="appendAdCopy(group.ads, ad)" x-bind:disabled="totalAds >= maxAds">Duplicar anuncio</button>
                                                    <button type="button" class="text-white/60 hover:text-white" x-on:click="removeAd(group.ads, ad, group)">Quitar</button>
                                                </div>
                                            </div>
                                        </template>
                                        <button type="button" class="px-2 py-1 text-sm font-semibold text-violet-200 hover:text-white disabled:opacity-40" x-on:click="addAd(group)" x-bind:disabled="totalAds >= maxAds">+ Agregar anuncio</button>
                                    </div>
                                </section>
                            </template>
                            <button type="button" class="{{ $quiet }} w-full text-left" x-on:click="addGroup()" x-bind:disabled="groups.length >= maxGroups">+ Agregar conjunto</button>
                            @if($resource === 'campaign')
                                <p class="px-2 text-xs text-white/70">Cada campaña nueva necesita un conjunto y cada conjunto necesita un anuncio.</p>
                            @endif
                        </div>
                    @else
                        <div class="space-y-2">
                            <template x-for="(ad, index) in ads" x-bind:key="ad.key">
                                <div class="min-w-0 rounded-lg border border-white/10 p-2">
                                    <button type="button" x-on:click="select(ad.key)" x-bind:data-meta-step-issue="issues[ad.key] ? '' : null" x-bind:aria-current="active === ad.key ? 'step' : null" x-bind:class="active === ad.key ? 'bg-violet-500/20 text-violet-100' : 'hover:bg-white/10'" class="w-full break-words rounded-lg px-2 py-1.5 text-left text-sm font-semibold" x-text="ad.name || 'Anuncio ' + (index + 1)"></button>
                                    <div class="mt-1 flex flex-wrap gap-3 px-2 text-xs">
                                        <button type="button" class="text-violet-200 hover:text-white disabled:opacity-40" x-on:click="appendAdCopy(ads, ad)" x-bind:disabled="totalAds >= maxAds">Duplicar anuncio</button>
                                        <button type="button" class="text-white/60 hover:text-white" x-on:click="removeAd(ads, ad, null)">Quitar</button>
                                    </div>
                                </div>
                            </template>
                            <button type="button" class="{{ $quiet }} w-full text-left" x-on:click="addAd()" x-bind:disabled="totalAds >= maxAds">+ Agregar anuncio</button>
                        </div>
                    @endif
                    <p class="mt-3 text-xs text-white/55" x-text="groups.length + ' de ' + maxGroups + ' conjuntos · ' + totalAds + ' de ' + maxAds + ' anuncios'" x-show="resource !== 'ad'"></p>
                    <p class="mt-3 text-xs text-white/55" x-text="totalAds + ' de ' + maxAds + ' anuncios'" x-show="resource === 'ad'"></p>
                </aside>

                <div class="min-w-0">
                    @if($campaignForm)
                        <form x-ref="campaignForm" data-editor-step="campaign" x-show="active === 'campaign'" x-on:change="$nextTick(() => readCampaign())" x-on:input="$nextTick(() => readCampaign())" x-on:submit.prevent="review()" class="space-y-3">
                            <h2 class="text-xl font-semibold">Campaña</h2>
                            <p class="text-sm text-white/70">El dataset, el evento de conversión y la página de Facebook se eligen en los conjuntos y anuncios.</p>
                            @include('advertising.campaign-fields', ['sections' => $campaignForm['sections'], 'campaignInitial' => $draft['campaign'] ?? []])
                        </form>
                    @endif
                    @if($resource !== 'ad')
                        <template x-for="group in groups" x-bind:key="group.key">
                            <div>
                                <template x-if="active === group.key">
                                    @include('advertising.meta-group-fields')
                                </template>
                                <template x-for="ad in group.ads" x-bind:key="ad.key">
                                    <div>
                                        <template x-if="active === ad.key">
                                            @include('advertising.meta-ad-fields', ['groupExpression' => 'group'])
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>
                    @else
                        <template x-for="ad in ads" x-bind:key="ad.key">
                            <div>
                                <template x-if="active === ad.key">
                                    @include('advertising.meta-ad-fields', ['groupExpression' => 'null'])
                                </template>
                            </div>
                        </template>
                    @endif
                </div>
            </div>
        @endif

        <section class="{{ $panel }}">
            @include('advertising.external', ['externalChoices' => ['Prueba A/B e informes de segmentos', 'Público guardado o segmentación detallada', 'Catálogo Advantage+ y formatos avanzados', 'Colaboración, mejoras creativas o vista previa por ubicación']])
            <p class="mt-2 text-xs text-white/60">El acceso a Meta Ads Manager desde aquí genera una alerta y queda en la bitácora.</p>
        </section>

        <dialog x-ref="dialog" aria-labelledby="meta-review-title" x-on:cancel="if (sending) $event.preventDefault()" class="fixed inset-0 m-auto max-h-[88vh] w-[min(92vw,54rem)] overflow-y-auto rounded-2xl border border-violet-300/25 bg-slate-950 p-0 text-white shadow-2xl backdrop:bg-black/70">
            <div class="space-y-4 p-5 sm:p-6">
                <header>
                    <h2 id="meta-review-title" class="text-xl font-bold">{{ $source ? 'Revisar duplicación' : 'Revisar antes de crear' }}</h2>
                    <p class="mt-1 text-sm text-white/65">Meta recibirá estos recursos en estado pausado.</p>
                    @if($retry && $legacy)
                        <p class="mt-2 text-sm text-amber-200">Revisa los valores recuperados de la bitácora antes de confirmar.</p>
                    @endif
                    <p class="mt-2 text-sm font-semibold text-violet-200" x-text="'Campañas ' + summaryCount('campaign') + ' · Conjuntos ' + summaryCount('group') + ' · Anuncios ' + summaryCount('ad')"></p>
                </header>
                <template x-for="(step, stepIndex) in summary" x-bind:key="stepIndex">
                    <section class="{{ $panel }}">
                        <p class="text-xs font-semibold text-violet-200" x-text="labels[step.resource]"></p>
                        <h3 class="break-words font-semibold" x-text="step.name"></h3>
                        <p class="mt-1 break-words text-xs text-white/60" x-show="step.parent" x-text="'Dentro de ' + step.parent"></p>
                        <dl class="mt-2 grid gap-x-5 gap-y-2 text-sm sm:grid-cols-2">
                            <template x-for="[label, value] in Object.entries(step.settings)" x-bind:key="label">
                                <div class="min-w-0">
                                    <dt class="text-xs text-white/55" x-text="label"></dt>
                                    <dd class="whitespace-pre-line break-words text-white/85" x-text="value"></dd>
                                </div>
                            </template>
                        </dl>
                    </section>
                </template>
                <p role="alert" x-show="reviewError" class="text-sm text-rose-200" x-text="reviewError"></p>
                <footer class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="{{ $quiet }}" x-bind:disabled="sending" x-on:click="$refs.dialog.close()">Volver a editar</button>
                    <button type="button" class="{{ $primary }}" x-bind:disabled="sending" x-on:click="confirm()" x-text="sending ? 'Enviando…' : (@js((bool) $source) ? 'Confirmar duplicación' : 'Confirmar creación')"></button>
                </footer>
            </div>
        </dialog>
    </div>
</x-app-layout>
