<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-indigo-200">Generador de URLs</h1>
    </x-slot>

@php
    $fieldLabel = function (string $label, bool $required, string $description): string {
        $badge = $required ? '<span class="ml-1 text-rose-300">*</span>' : '';

        return '<span class="inline-flex items-center gap-1">'.$label.$badge.'<span title="'.e($description).'" aria-label="'.e($description).'" class="ml-1 inline-flex h-4 w-4 cursor-help items-center justify-center rounded-full border border-white/20 text-[10px] text-white/60">i</span></span>';
    };
@endphp
<style>
    @media (max-width: 767px) {
        .url-generator-table-wrap { overflow: visible; }
        .url-generator-table { display: block; min-width: 0 !important; }
        .url-generator-table thead { display: none; }
        .url-generator-table tbody { display: grid; gap: .75rem; padding: .75rem; }
        .url-generator-table tbody tr { display: block; overflow: hidden; border: 1px solid rgb(255 255 255 / .12); border-radius: 1rem; background: rgb(2 6 23 / .4); transition: opacity .2s; }
        .url-generator-table tbody td { display: grid; grid-template-columns: minmax(6.5rem, 34%) minmax(0, 1fr); align-items: center; gap: .75rem; border: 0; border-bottom: 1px solid rgb(255 255 255 / .08); padding: .75rem; }
        .url-generator-table tbody td::before { content: attr(data-label); color: rgb(255 255 255 / .55); font-size: .7rem; font-weight: 600; }
        .url-generator-table tbody td:last-child { display: flex; justify-content: flex-end; border: 0; padding: .5rem .75rem; }
        .url-generator-table tbody td:last-child::before { content: none; }
        .url-generator-table tbody td[data-label="Resultados"] { align-items: start; }
        .url-generator-table tbody td[data-label="Resultados"] > div { min-width: 0; }
        .url-generator-table .result-group { flex-wrap: wrap; }
        .url-generator-table .result-group input { min-width: 0; }
    }
</style>
<div class="min-w-0 flex-1 px-4 py-5 sm:px-6">
    <section class="mx-auto max-w-[1800px] space-y-4">
        <div class="flex flex-col gap-4 rounded-2xl border border-white/10 bg-zinc-950/25 p-4 backdrop-blur sm:flex-row sm:items-center sm:justify-between sm:p-5">
            <div>
                <h2 class="text-lg font-semibold text-white">Generación masiva</h2>
                <p class="mt-1 text-sm text-white/60">Completa los datos de cada campaña. La URL y el nombre se generan automáticamente.</p>
            </div>
            <button type="button" onclick="addRow()" class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-teal-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-300 focus:ring-offset-2 focus:ring-offset-slate-950">
                <span aria-hidden="true" class="text-lg leading-none">+</span>
                Agregar campaña
            </button>
        </div>

        <div class="rounded-2xl border border-white/10 bg-zinc-950/25 shadow-xl backdrop-blur">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 border-b border-white/10 px-4 py-3 text-xs text-white/60 sm:px-5">
                <span><span class="text-rose-300">*</span> Campo requerido</span>
                <span>Los campos opcionales se pueden dejar vacíos</span>
                <span class="sm:ml-auto">En móvil, cada campaña se muestra como una tarjeta</span>
            </div>
            <div class="url-generator-table-wrap overflow-x-auto">
                <table class="url-generator-table w-full min-w-[1700px] border-collapse text-left">
                    <thead>
                        <tr class="bg-slate-950/50 text-[11px] font-semibold uppercase tracking-wide text-white/60">
                            <th class="w-[280px] px-4 py-3">URL base <span class="text-rose-300">*</span></th>
                            <th class="w-[150px] px-3 py-3">{!! $fieldLabel('Source', true, 'Define la fuente y las opciones de seguimiento disponibles.') !!}</th>
                            <th class="w-[150px] px-3 py-3">{!! $fieldLabel('Origen', true, 'Se habilita al seleccionar una fuente y muestra sus orígenes activos.') !!}</th>
                            <th class="w-[150px] px-3 py-3">{!! $fieldLabel('Plataforma', true, 'Se habilita al seleccionar un origen y muestra las plataformas activas.') !!}</th>
                            <th class="w-[150px] px-3 py-3">{!! $fieldLabel('Site link', false, 'Opcional para Google; no aplica para Meta.') !!}</th>
                            <th class="w-[140px] px-3 py-3">{!! $fieldLabel('Geo', true, 'Ubicación o mercado de la campaña.') !!}</th>
                            <th class="w-[140px] px-3 py-3">{!! $fieldLabel('Idioma', false, 'Idioma asociado a la campaña.') !!}</th>
                            <th class="w-[180px] px-3 py-3">{!! $fieldLabel('Objetivo', false, 'Objetivo de la campaña.') !!}</th>
                            <th class="min-w-[320px] border-l border-white/10 px-3 py-3">Resultados</th>
                            <th class="w-12 px-2 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody id="matrixBody" class="divide-y divide-white/10"></tbody>
                </table>
            </div>
        </div>
    </section>
</div>
    <script>
        const optionsData = @json($options);
        const googleSourceIds = new Set(@json($googleSourceIds ?? []));

        function addRow() {
            const tbody = document.getElementById('matrixBody');
            const id = Date.now();
            const row = document.createElement('tr');
            row.id = `row-${id}`;
            row.className = 'transition hover:bg-white/[0.03]';

            row.innerHTML = `
                <td data-label="URL base" class="px-4 py-3">
                    <input type="text" placeholder="https://ejemplo.com"
                        aria-label="URL base de la campaña"
                        class="base-url w-full rounded-lg border border-white/10 bg-slate-950/50 p-2.5 text-xs text-white placeholder-white/35 outline-none transition focus:border-teal-400 focus:ring-1 focus:ring-teal-400"
                        oninput="updateResults(${id})">
                </td>
                <td data-label="Source" class="px-3 py-3">${createObjectSelect('source', optionsData.source, id, false, 'Seleccionar source')}</td>
                <td data-label="Origen" class="px-3 py-3">${createObjectSelect('origin', [], id, true, 'Selecciona source')}</td>
                <td data-label="Plataforma" class="px-3 py-3">${createObjectSelect('platform', [], id, true, 'Selecciona origen')}</td>
                <td data-label="Site link" class="px-3 py-3">${createObjectSelect('site_link', [], id, true, 'Selecciona source')}</td>
                <td data-label="Geo" class="px-3 py-3">${createKeyValueSelect('geo', optionsData.geo, id, false, 'Seleccionar geo')}</td>
                <td data-label="Idioma" class="px-3 py-3">${createKeyValueSelect('language', optionsData.language, id, false, 'Opcional')}</td>
                <td data-label="Objetivo" class="px-3 py-3">${createKeyValueSelect('campaign_objective', optionsData.campaign_objective, id, false, 'Opcional')}</td>
                <td data-label="Resultados" class="border-l border-white/10 bg-slate-950/20 px-3 py-3">
                    <div class="space-y-2">
                        <div class="result-group flex items-center gap-2">
                            <input type="text" readonly aria-label="URL generada" class="result-url w-full rounded-lg border border-white/10 bg-white/5 p-2.5 text-xs text-white/80 placeholder-white/35" placeholder="Completa los campos requeridos">
                            <button type="button" onclick="copyToClipboard(this)" class="shrink-0 rounded-lg bg-teal-600/20 px-3 py-2.5 text-[10px] font-semibold text-teal-100 transition hover:bg-teal-600/40">Copiar URL</button>
                        </div>
                        <div class="result-group flex items-center gap-2">
                            <input type="text" readonly aria-label="Nombre de campaña" class="result-title w-full rounded-lg border border-white/10 bg-white/5 p-2.5 text-xs font-medium text-white/75 placeholder-white/35" placeholder="Nombre de campaña">
                            <button type="button" onclick="copyToClipboard(this)" class="shrink-0 rounded-lg border border-white/10 bg-white/5 px-3 py-2.5 text-[10px] font-semibold text-white/75 transition hover:bg-white/10">Copiar nombre</button>
                        </div>
                    </div>
                </td>
                <td data-label="Acciones" class="px-2 py-3 text-center">
                    <button type="button" onclick="removeRow(${id})" class="rounded-lg p-2 text-white/45 transition hover:bg-rose-500/15 hover:text-rose-200 focus:outline-none focus:ring-2 focus:ring-rose-300" title="Eliminar campaña" aria-label="Eliminar campaña">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                </td>
            `;

            tbody.appendChild(row);
        }

        function createObjectSelect(name, data, id, disabled, placeholder) {
            const disabledAttr = disabled ? 'disabled' : '';
            let html = `<select onchange="handleSelectChange(${id}, '${name}')" class="select-${name} w-full rounded-lg border border-white/10 bg-slate-950/50 p-2.5 text-xs text-white outline-none transition focus:border-teal-400 focus:ring-1 focus:ring-teal-400 disabled:cursor-not-allowed disabled:opacity-45" ${disabledAttr}>`;
            html += `<option value="">${escapeHtml(placeholder)}</option>`;

            data.forEach((item) => {
                html += `<option value="${escapeHtml(item.id)}" data-code="${escapeHtml(item.code)}" data-label="${escapeHtml(item.label)}">${escapeHtml(item.label)}</option>`;
            });

            return html + '</select>';
        }

        function createKeyValueSelect(name, data, id, disabled, placeholder) {
            const disabledAttr = disabled ? 'disabled' : '';
            let html = `<select onchange="updateResults(${id})" class="select-${name} w-full rounded-lg border border-white/10 bg-slate-950/50 p-2.5 text-xs text-white outline-none transition focus:border-teal-400 focus:ring-1 focus:ring-teal-400 disabled:cursor-not-allowed disabled:opacity-45" ${disabledAttr}>`;
            html += `<option value="">${escapeHtml(placeholder)}</option>`;

            Object.entries(data).forEach(([code, label]) => {
                html += `<option value="${escapeHtml(code)}" data-label="${escapeHtml(label)}">${escapeHtml(label)}</option>`;
            });

            return html + '</select>';
        }

        function handleSelectChange(id, name) {
            const row = document.getElementById(`row-${id}`);

            if (name === 'source') {
                resetSelect(row.querySelector('.select-origin'), 'Selecciona source');
                resetSelect(row.querySelector('.select-platform'), 'Selecciona origen');
                resetSelect(row.querySelector('.select-site_link'), 'Selecciona source');
                hydrateOrigins(row);
                hydrateSiteLinks(row);
            }

            if (name === 'origin') {
                resetSelect(row.querySelector('.select-platform'), 'Selecciona origen');
                hydratePlatforms(row);
            }

            updateResults(id);
        }

        function hydrateOrigins(row) {
            const sourceId = row.querySelector('.select-source').value;
            const select = row.querySelector('.select-origin');
            const origins = optionsData.origin.filter((origin) => origin.source_id === sourceId);
            fillObjectSelect(select, origins, sourceId ? 'Seleccionar origen' : 'Selecciona source', !sourceId);
        }

        function hydratePlatforms(row) {
            const sourceId = row.querySelector('.select-source').value;
            const originId = row.querySelector('.select-origin').value;
            const select = row.querySelector('.select-platform');
            const platforms = optionsData.platform.filter((platform) => platform.source_ids.includes(sourceId));
            fillObjectSelect(select, platforms, originId ? 'Seleccionar plataforma' : 'Selecciona origen', !originId);
        }

        function hydrateSiteLinks(row) {
            const sourceId = row.querySelector('.select-source').value;
            const select = row.querySelector('.select-site_link');
            const siteLinks = optionsData.site_link.filter((siteLink) => siteLink.source_id === sourceId);
            const isGoogle = googleSourceIds.has(sourceId);
            const placeholder = isGoogle ? 'Opcional para Google' : 'No aplica';
            fillObjectSelect(select, isGoogle ? siteLinks : [], sourceId ? placeholder : 'Selecciona source', !isGoogle || siteLinks.length === 0);
        }

        function fillObjectSelect(select, data, placeholder, disabled) {
            select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>`;
            data.forEach((item) => {
                const option = document.createElement('option');
                option.value = item.id;
                option.dataset.code = item.code;
                option.dataset.label = item.label;
                option.textContent = item.label;
                select.appendChild(option);
            });
            select.disabled = disabled;
        }

        function resetSelect(select, placeholder) {
            select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>`;
            select.disabled = true;
        }

        function updateResults(id) {
            const row = document.getElementById(`row-${id}`);
            const baseUrl = row.querySelector('.base-url').value.trim().replace(/\/+$/, '');

            const sourceEl = row.querySelector('.select-source');
            const originEl = row.querySelector('.select-origin');
            const platformEl = row.querySelector('.select-platform');
            const siteLinkEl = row.querySelector('.select-site_link');
            const geoEl = row.querySelector('.select-geo');
            const langEl = row.querySelector('.select-language');
            const campaignObjectiveEl = row.querySelector('.select-campaign_objective');

            const isGoogle = googleSourceIds.has(sourceEl.value);

            if (baseUrl && sourceEl.value && originEl.value && platformEl.value && geoEl.value) {
                const source = selectedData(sourceEl);
                const origin = selectedData(originEl);
                const platform = selectedData(platformEl);
                const siteLink = selectedData(siteLinkEl);
                const geo = selectedData(geoEl);
                const language = selectedData(langEl);
                const campaignObjective = selectedData(campaignObjectiveEl);

                const leadParts = [origin.code, platform.code, geo.code];
                if (language.code) leadParts.push(language.code);
                const lead = leadParts.join('-');

                const titleParts = [source.label, origin.label, platform.label, geo.label];
                if (language.label) titleParts.push(language.label);
                if (siteLink.label) titleParts.push(siteLink.label);
                row.querySelector('.result-title').value = titleParts.join(' | ');

                const params = [
                    ['effective_lead', lead],
                    ['gad_source', source.code],
                    ['campaign_origin', origin.code],
                    ['platform', platform.code],
                    ['geo', geo.code],
                ];

                if (language.code) params.push(['language', language.code]);
                if (campaignObjective.code) params.push(['campaign_objective', campaignObjective.code]);
                if (siteLink.code) params.push(['site_link', siteLink.code]);

                let finalUrl = baseUrl + (baseUrl.includes('?') ? '&' : '/?') + params.map(([key, value]) => `${key}=${encodeURIComponent(value)}`).join('&');

                if (isGoogle) {
                    finalUrl += '&' + [
                        'utm_source=google',
                        'utm_medium=cpc',
                        'utm_campaign={campaignid}',
                        'utm_content={creative}',
                        'google_ad_id={creative}',
                        'google_adgroup_id={adgroupid}',
                        'google_campaign_id={campaignid}',
                        'matchtype={matchtype}',
                        'device={device}',
                    ].join('&');
                }

                row.querySelector('.result-url').value = finalUrl;
            } else {
                row.querySelector('.result-url').value = '';
                row.querySelector('.result-title').value = '';
            }
        }

        function selectedData(select) {
            if (!select.value) {
                return {
                    code: '',
                    label: '',
                };
            }

            const selected = select.selectedOptions[0];

            return {
                code: selected?.dataset?.code || select.value || '',
                label: selected?.dataset?.label || selected?.text || '',
            };
        }

        function copyToClipboard(btn) {
            const input = btn.previousElementSibling;
            if (input.value) {
                navigator.clipboard.writeText(input.value);
                const originalText = btn.innerText;
                btn.innerText = 'COPIADO';
                btn.classList.add('bg-emerald-500');
                setTimeout(() => {
                    btn.innerText = originalText;
                    btn.classList.remove('bg-emerald-500');
                }, 1200);
            }
        }

        function removeRow(id) {
            const row = document.getElementById(`row-${id}`);
            row.classList.add('opacity-0');
            setTimeout(() => row.remove(), 200);
        }

        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function ensureCampaignRow() {
            const tbody = document.getElementById('matrixBody');

            if (tbody && tbody.children.length === 0) {
                addRow();
            }
        }

        ensureCampaignRow();
        document.addEventListener('livewire:navigated', ensureCampaignRow);
    </script>
</x-app-layout>
