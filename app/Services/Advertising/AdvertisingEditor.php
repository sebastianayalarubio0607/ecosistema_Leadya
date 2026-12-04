<?php

namespace App\Services\Advertising;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class AdvertisingEditor
{
    public function resources(string $platform): array
    {
        return $platform === 'meta'
            ? ['campaign' => 'Campañas', 'group' => 'Conjuntos de anuncios', 'ad' => 'Anuncios', 'creative' => 'Creatividades', 'form' => 'Formularios instantáneos', 'image' => 'Imágenes', 'video' => 'Videos']
            : ['campaign' => 'Campañas', 'group' => 'Grupos de anuncios', 'ad' => 'Anuncios', 'asset-group' => 'Grupos de recursos', 'asset' => 'Recursos', 'campaign-asset' => 'Recursos de campaña', 'group-asset' => 'Recursos de grupo de anuncios', 'asset-group-asset' => 'Vínculos de grupos de recursos', 'asset-group-signal' => 'Señales de grupos de recursos', 'campaign-criterion' => 'Segmentación de campaña', 'group-criterion' => 'Palabras clave y segmentación de grupo', 'conversion-config' => 'Configuración de conversión de campaña', 'conversion-goal' => 'Objetivos de conversión', 'conversion' => 'Acciones de conversión'];
    }

    public function supports(string $platform, string $resource, string $action): bool
    {
        return match ($resource) {
            'creative', 'asset', 'image', 'video' => $action === 'create',
            'form' => in_array($action, ['create', 'activate', 'remove'], true),
            'conversion-goal', 'conversion-config' => $action === 'update',
            'campaign-criterion', 'group-criterion' => in_array($action, ['create', 'update', 'remove'], true),
            'campaign-asset', 'group-asset', 'asset-group-asset', 'asset-group-signal' => in_array($action, ['create', 'remove'], true),
            'conversion' => in_array($action, ['create', 'update', 'activate', 'pause', 'remove'], true),
            default => in_array($resource, ['campaign', 'group', 'ad', 'asset-group'], true),
        };
    }

    public function parentKind(string $resource): ?string
    {
        return match ($resource) {
            'group', 'asset-group', 'campaign-asset', 'campaign-criterion', 'conversion-goal', 'conversion-config' => 'campaign',
            'ad', 'group-asset', 'group-criterion' => 'group',
            'asset-group-asset', 'asset-group-signal' => 'asset-group',
            default => null,
        };
    }

    public function fields(string $platform, string $resource, bool $creating): array
    {
        $name = ['name' => ['Nombre', 'text']];
        $url = ['landing_url' => ['URL de destino', 'url']];

        if ($platform === 'meta') {
            return match ($resource) {
                'campaign' => $name + ($creating ? ['objective' => ['Objetivo', ['OUTCOME_LEADS', 'OUTCOME_SALES', 'OUTCOME_TRAFFIC', 'OUTCOME_ENGAGEMENT', 'OUTCOME_AWARENESS', 'OUTCOME_APP_PROMOTION']]] : [])
                    + [
                        'daily_budget' => ['Presupuesto diario', 'meta-money', 'daily_budget'],
                        'lifetime_budget' => ['Presupuesto total', 'meta-money', 'lifetime_budget'],
                        'spend_cap' => ['Límite de gasto de la campaña', 'meta-money', 'spend_cap'],
                        'bid_strategy' => ['Estrategia de puja', $this->metaBidStrategies()],
                        'start_time' => ['Inicio', 'meta-date', 'start_time'], 'stop_time' => ['Fin', 'meta-date', 'stop_time'],
                        'is_adset_budget_sharing_enabled' => ['Compartir presupuesto entre conjuntos', 'boolean', 'is_adset_budget_sharing_enabled'],
                    ],
                'group' => $name + ($creating ? ['campaign_id' => ['ID de campaña', 'text']] : []) + [
                    'destination_type' => ['Destino', MetaComposition::DESTINATIONS], 'optimization_goal' => ['Objetivo de rendimiento', MetaComposition::GOALS],
                    'billing_event' => ['Evento de facturación', ['IMPRESSIONS', 'LINK_CLICKS', 'APP_INSTALLS', 'THRUPLAY', 'POST_ENGAGEMENT', 'PAGE_LIKES']],
                    'daily_budget' => ['Presupuesto diario', 'meta-money', 'daily_budget'],
                    'lifetime_budget' => ['Presupuesto total', 'meta-money', 'lifetime_budget'],
                    'daily_min_spend_target' => ['Objetivo de gasto mínimo diario', 'meta-money', 'daily_min_spend_target'],
                    'daily_spend_cap' => ['Límite de gasto diario', 'meta-money', 'daily_spend_cap'],
                    'lifetime_min_spend_target' => ['Objetivo de gasto mínimo total', 'meta-money', 'lifetime_min_spend_target'],
                    'lifetime_spend_cap' => ['Límite de gasto total', 'meta-money', 'lifetime_spend_cap'],
                    'bid_amount' => ['Límite de puja o costo objetivo', 'meta-money', 'bid_amount'],
                    'bid_strategy' => ['Estrategia de puja', $this->metaBidStrategies()],
                    'start_time' => ['Inicio', 'meta-date', 'start_time'], 'end_time' => ['Fin', 'meta-date', 'end_time'],
                    'pixel_id' => ['ID del píxel o dataset', 'text'], 'conversion_event' => ['Evento de conversión web', MetaComposition::EVENTS],
                    'age_min' => ['Edad mínima', 'age', 'targeting.age_min'], 'age_max' => ['Edad máxima', 'age', 'targeting.age_max'],
                    'dsa_beneficiary' => ['Beneficiario', 'text'], 'dsa_payor' => ['Pagador', 'text'],
                ],
                'ad' => $name + ($creating ? ['adset_id' => ['ID del conjunto de anuncios', 'text']] : []) + [
                    'creative_id' => ['ID de la creatividad', 'text'], 'conversion_domain' => ['Dominio de conversión', 'text'],
                    'ad_schedule_start_time' => ['Inicio del anuncio', 'meta-date', 'ad_schedule_start_time'],
                    'ad_schedule_end_time' => ['Fin del anuncio', 'meta-date', 'ad_schedule_end_time'],
                ],
                'creative' => $name + $url + [
                    'url_tags' => ['Parámetros de URL / UTM', 'text'], 'lead_form_id' => ['ID del formulario instantáneo', 'text'],
                    'message' => ['Texto principal', 'text'], 'headline' => ['Título', 'text'], 'description' => ['Descripción', 'text'],
                    'image_hash' => ['Hash de la imagen en Meta', 'text'], 'cta' => ['Botón de llamada a la acción', 'text'],
                ],
                'form' => $name + ['privacy_url' => ['URL de la política de privacidad', 'url'], 'locale' => ['Idioma y región (por ejemplo ES_LA)', 'text'], 'question_types' => ['Tipos de preguntas (uno por línea, por ejemplo FULL_NAME, EMAIL, PHONE)', 'textarea'], 'follow_up_action_url' => ['URL después del formulario', 'url'],
                    'question_page_custom_headline' => ['Encabezado de las preguntas', 'text'],
                    'is_optimized_for_quality' => ['Optimizar para calidad', 'boolean', 'is_optimized_for_quality'],
                    'is_phone_sms_verify_enabled' => ['Verificación telefónica por SMS', 'boolean', 'is_phone_sms_verify_enabled'],
                ],
                'video' => ['file_url' => ['URL pública del archivo de video', 'url'], 'title' => ['Título', 'text'], 'description' => ['Descripción', 'text']],
                default => [],
            };
        }

        $tracking = ['trackingUrlTemplate' => ['Plantilla de seguimiento', 'text'], 'finalUrlSuffix' => ['Sufijo de URL final', 'text']];

        return match ($resource) {
            'campaign' => $name + ($creating ? ['advertisingChannelType' => ['Tipo', ['SEARCH', 'DISPLAY', 'SHOPPING', 'MULTI_CHANNEL', 'DEMAND_GEN', 'PERFORMANCE_MAX', 'HOTEL', 'LOCAL_SERVICES', 'VIDEO']]] : [])
                + [
                    'budget' => ['Importe del presupuesto diario', 'money'],
                    'total_budget' => ['Importe del presupuesto total', 'micros-money', 'budgetSettings.totalAmountMicros'],
                    'bidding_mode' => ['Estrategia de puja', ['targetSpend', 'maximizeConversions', 'maximizeConversionValue', 'manualCpc', 'targetCpa', 'targetRoas', 'targetImpressionShare', 'targetCpm']],
                    'containsEuPoliticalAdvertising' => ['Publicidad política en la Unión Europea', ['DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING', 'CONTAINS_EU_POLITICAL_ADVERTISING']],
                    'startDateTime' => ['Inicio (AAAA-MM-DD hh:mm:ss)', 'text'], 'endDateTime' => ['Fin (AAAA-MM-DD hh:mm:ss)', 'text'],
                ] + $tracking,
            'group' => $name + ($creating ? ['campaign' => ['ID de campaña', 'text'], 'type' => ['Tipo de grupo', 'text']] : []) + $tracking + [
                'cpcBidMicros' => ['Puja de CPC', 'micros-money', 'cpcBidMicros'],
                'cpmBidMicros' => ['Puja de CPM', 'micros-money', 'cpmBidMicros'],
                'cpvBidMicros' => ['Puja de CPV', 'micros-money', 'cpvBidMicros'],
                'targetCpaMicros' => ['CPA objetivo', 'micros-money', 'targetCpaMicros'],
                'targetCpmMicros' => ['CPM objetivo', 'micros-money', 'targetCpmMicros'],
                'optimizedTargetingEnabled' => ['Segmentación optimizada', 'boolean', 'optimizedTargetingEnabled'],
            ],
            'ad' => ($creating ? ['adGroup' => ['ID del grupo', 'text']] : []) + $url + $tracking + [
                'headlines' => ['Títulos (uno por línea, anuncios adaptables de búsqueda)', 'textarea'],
                'descriptions' => ['Descripciones (una por línea, anuncios adaptables de búsqueda)', 'textarea'],
            ],
            'asset-group' => $name + ($creating ? ['campaign' => ['ID de campaña', 'text']] : []) + $url + [
                'path1' => ['Ruta visible 1', 'text'], 'path2' => ['Ruta visible 2', 'text'],
                'mobile_urls' => ['URLs finales para móviles (una por línea)', 'urls', 'finalMobileUrls'],
            ] + ($creating ? $this->assetGroupFields() : []),
            'asset' => $name + [
                'asset_text' => ['Texto del recurso', 'textarea', 'textAsset.text'],
                'youtube_video' => ['ID del video en YouTube', 'text', 'youtubeVideoAsset.youtubeVideoId'],
            ],
            'campaign-criterion', 'group-criterion' => ($creating ? ($resource === 'campaign-criterion' ? ['campaign' => ['ID de campaña', 'text']] : ['adGroup' => ['ID del grupo', 'text']]) + [
                'keyword' => ['Palabra clave', 'text', 'keyword.text'], 'match' => ['Concordancia', ['BROAD' => 'Amplia', 'PHRASE' => 'De frase', 'EXACT' => 'Exacta'], 'keyword.matchType'],
                'location' => ['ID de ubicación', 'reference:geoTargetConstants', 'location.geoTargetConstant'],
                'language' => ['ID de idioma', 'reference:languageConstants', 'language.languageConstant'],
                'negative' => ['Excluir esta segmentación', 'boolean', 'negative'],
            ] : []) + ($resource === 'group-criterion' ? ['cpcBidMicros' => ['Puja de CPC', 'micros-money', 'cpcBidMicros']] : ['bidModifier' => ['Multiplicador de puja', 'number', 'bidModifier']]),
            'campaign-asset', 'group-asset', 'asset-group-asset' => match ($resource) {
                'campaign-asset' => ['campaign' => ['ID de campaña', 'text']],
                'group-asset' => ['adGroup' => ['ID del grupo', 'text']],
                default => ['assetGroup' => ['ID del grupo de recursos', 'text']],
            } + [
                'asset_id' => ['ID del recurso de la cuenta', 'reference:assets', 'asset'],
                'fieldType' => ['Tipo de vínculo', $this->assetTypes()],
            ],
            'asset-group-signal' => [
                'assetGroup' => ['ID del grupo de recursos', 'text'],
                'search_theme' => ['Tema de búsqueda', 'text', 'searchTheme.text'],
                'audience_id' => ['ID de la audiencia de la cuenta', 'reference:audiences', 'audience.audience'],
            ],
            'conversion' => $name + ($creating ? ['type' => ['Tipo de conversión (por ejemplo WEBPAGE)', 'text'], 'category' => ['Categoría (por ejemplo SUBMIT_LEAD_FORM)', 'text']] : []) + [
                'primaryForGoal' => ['Acción principal', 'boolean', 'primaryForGoal'],
                'countingType' => ['Recuento', ['ONE_PER_CLICK' => 'Una por clic', 'MANY_PER_CLICK' => 'Todas']],
                'clickThroughLookbackWindowDays' => ['Ventana tras clic (días)', 'integer', 'clickThroughLookbackWindowDays'],
                'viewThroughLookbackWindowDays' => ['Ventana tras visualización (días)', 'integer', 'viewThroughLookbackWindowDays'],
                'default_value' => ['Valor predeterminado de conversión', 'major-money', 'valueSettings.defaultValue'],
                'alwaysUseDefaultValue' => ['Usar siempre el valor predeterminado', 'boolean', 'valueSettings.alwaysUseDefaultValue'],
            ],
            'conversion-goal' => ['biddable' => ['Incluir objetivo en las pujas', 'boolean', 'biddable']],
            'conversion-config' => ['goalConfigLevel' => ['Origen de objetivos de conversión', ['CUSTOMER' => 'Cuenta', 'CAMPAIGN' => 'Campaña']], 'custom_goal' => ['ID de objetivo personalizado', 'reference:customConversionGoals', 'customConversionGoal']],
            default => [],
        };
    }

    public function defaults(string $platform, string $resource, array $data, ?array $currency, bool $includeCreationFields = false): array
    {
        $record = $platform === 'google' && $resource === 'ad' ? ($data['ad'] ?? []) : $data;
        $aliases = $platform === 'meta' ? [
            'pixel_id' => 'promoted_object.pixel_id', 'conversion_event' => 'promoted_object.custom_event_type', 'creative_id' => 'creative.id',
        ] : [
            'budget' => 'budget_details.amountMicros', 'total_budget' => 'budget_details.totalAmountMicros', 'landing_url' => 'finalUrls.0',
            'headlines' => 'responsiveSearchAd.headlines', 'descriptions' => 'responsiveSearchAd.descriptions',
        ];
        $defaults = [];
        foreach ($this->fields($platform, $resource, $includeCreationFields) as $key => $field) {
            [, $type, $path] = $field + [2 => null];
            $value = data_get($record, $aliases[$key] ?? $path ?? $key);
            if ($value === null) {
                continue;
            }
            $defaults[$key] = match (true) {
                in_array($type, ['meta-money', 'micros-money', 'money'], true) => $currency ? self::fromUnits((string) $value, $type === 'meta-money' ? $currency['decimals'] : 6) : null,
                $type === 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                $type === 'meta-date' => \Carbon\CarbonImmutable::parse($value)->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i'),
                $type === 'urls' => implode("\n", $value),
                in_array($key, ['headlines', 'descriptions'], true) => implode("\n", array_column($value, 'text')),
                is_string($type) && str_starts_with($type, 'reference:') => Str::afterLast($value, '/'),
                default => is_scalar($value) ? (string) $value : null,
            };
        }

        return $defaults;
    }

    public function details(string $platform, string $resource, array $data, ?array $currency): array
    {
        $defaults = $this->defaults($platform, $resource, $data, $currency, true);
        $sections = [];
        foreach ($this->sections($this->fields($platform, $resource, true)) as $section => $fields) {
            foreach ($fields as $key => [$label, $type]) {
                $value = $defaults[$key] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                if (is_array($type) && ! array_is_list($type)) {
                    $value = $type[$value] ?? $value;
                } elseif ($type === 'boolean') {
                    $value = $value === '1' ? 'Sí' : 'No';
                } elseif ($this->isMoney($type) && $currency) {
                    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
                    $value = $currency['code'].' '.preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).($fraction === '' ? '' : ','.$fraction);
                }
                $sections[$section][$label] = $value;
            }
        }
        $sections['Configuración general']['Estado'] = $data['status'] ?? null;
        if ($platform === 'meta' && $resource === 'campaign') {
            $sections['Configuración general']['Categorías de anuncios especiales'] = self::specialCategories($data);
            $sections['Configuración general']['Tipo de compra'] = ['AUCTION' => 'Subasta', 'RESERVED' => 'Reserva'][$data['buying_type'] ?? ''] ?? null;
        }
        if ($platform === 'meta' && $resource === 'group') {
            $locations = MetaLocations::current($data['targeting'] ?? []);
            $countries = MetaLocations::countries();
            $sections['Segmentación']['Países'] = implode(', ', array_map(fn ($code) => $countries[$code] ?? $code, $locations['countries']));
            $sections['Segmentación']['Marcadores con radio'] = implode("\n", array_map(MetaLocations::pinLabel(...), $locations['locations']));
        }

        return array_filter(array_map(fn ($settings) => array_filter($settings, fn ($value) => $value !== null && $value !== ''), $sections));
    }

    public static function specialCategories(array $campaign): string
    {
        $labels = [
            'HOUSING' => 'Vivienda', 'EMPLOYMENT' => 'Empleo', 'FINANCIAL_PRODUCTS_SERVICES' => 'Productos y servicios financieros',
            'CREDIT' => 'Crédito', 'ISSUES_ELECTIONS_POLITICS' => 'Temas sociales, elecciones o política', 'ONLINE_GAMBLING_AND_GAMING' => 'Juegos de azar y apuestas',
        ];
        $categories = array_diff($campaign['special_ad_categories'] ?? [], ['NONE']);

        return $categories ? implode(', ', array_map(fn ($key) => $labels[$key] ?? $key, $categories)) : 'Ninguna';
    }

    public function isMoney(mixed $type): bool
    {
        return in_array($type, ['meta-money', 'micros-money', 'money', 'major-money'], true);
    }

    public function hasMoneyFields(array $fields): bool
    {
        return collect($fields)->contains(fn ($field) => $this->isMoney($field[1]));
    }

    public function sections(array $fields): array
    {
        $sections = [];
        foreach ($fields as $key => $field) {
            $section = match (true) {
                $this->isMoney($field[1]), str_contains(strtolower($key), 'bid') => 'Presupuesto y puja',
                str_contains(strtolower($key), 'time') || str_contains(strtolower($key), 'date') => 'Calendario',
                in_array($key, ['landing_url', 'trackingUrlTemplate', 'finalUrlSuffix', 'url_tags', 'conversion_domain', 'mobile_urls'], true) => 'Destino y seguimiento',
                in_array($key, ['destination_type', 'optimization_goal', 'billing_event', 'pixel_id', 'conversion_event'], true) => 'Conversión',
                str_starts_with($key, 'link_'), in_array($key, ['search_themes', 'asset_id', 'fieldType', 'creative_id'], true) => 'Recursos asociados',
                in_array($key, ['age_min', 'age_max', 'keyword', 'match', 'negative', 'location', 'language', 'optimizedTargetingEnabled'], true) => 'Segmentación',
                default => 'Configuración general',
            };
            $sections[$section][$key] = $field;
        }

        return $sections;
    }

    public function payload(string $platform, string $resource, bool $creating, ?string $advanced, array $inputs, ?AdvertisingAccount $account = null, ?array $currency = null, ?array $before = null, bool $structured = false, ?array $geo = null): array
    {
        $data = $this->decode($advanced);
        $fields = $this->fields($platform, $resource, $creating);
        if ($structured && $before !== null) {
            foreach ($this->defaults($platform, $resource, $before, $currency) as $key => $current) {
                if (isset($inputs[$key]) && $this->unchanged($inputs[$key], $current, $fields[$key][1])) {
                    unset($inputs[$key]);
                }
            }
        }
        $rules = $labels = [];
        foreach ($fields as $field => [$label, $type]) {
            $labels['values.'.$field] = mb_strtolower($label);
            $rules['values.'.$field] = match (true) {
                $type === 'url' => 'nullable|string|max:2048|url:http,https',
                $structured && $this->isMoney($type) => ['nullable', 'string', 'regex:/^\d{1,'.($platform === 'meta' ? '14' : '12').'}'.(! empty($currency['decimals']) ? '(?:\.\d{1,'.$currency['decimals'].'})?' : '').'$/D'],
                $type === 'money' => ['nullable', 'regex:/^\d{1,10}(?:\.\d{1,6})?$/D'],
                $structured && is_array($type) => ['nullable', 'string', Rule::in(array_is_list($type) ? $type : array_keys($type))],
                $structured && $type === 'meta-date' => 'nullable|date_format:Y-m-d\TH:i',
                $type === 'boolean' => 'nullable|in:0,1',
                $type === 'integer' => 'nullable|integer|min:0|max:99999',
                $type === 'number' => 'nullable|numeric|min:0|max:100000',
                $type === 'age' => 'nullable|integer|between:18,65',
                is_string($type) && str_starts_with($type, 'reference:') => 'nullable|digits_between:1,25',
                default => 'nullable|string|max:8000',
            };
        }
        Validator::make(['values' => $inputs], $rules, [], $labels)->validate();

        $values = array_filter(array_intersect_key($inputs, $fields), fn ($value) => $value !== null && $value !== '');
        foreach (['campaign_id', 'adset_id', 'creative_id', 'lead_form_id', 'pixel_id', 'campaign', 'adGroup', 'assetGroup'] as $id) {
            if (isset($values[$id]) && ! ctype_digit($values[$id])) {
                throw ValidationException::withMessages(['values.'.$id => 'Ingresa un ID numérico.']);
            }
        }

        if ($structured && $account) {
            $native = [];
            foreach ($values as $key => $value) {
                [, $type, $path] = $fields[$key] + [2 => null];
                if ($this->isMoney($type)) {
                    $this->validateMoney($key, $value, $currency, $platform);
                }
                if ($path === null) {
                    continue;
                }
                data_set($native, $path, $this->nativeValue($value, $type, $account, $currency, $key));
                unset($values[$key]);
            }
            if ($platform === 'google') {
                $this->addAssetGroupChildren($values, $native, $account);
                $native = $this->objects($native);
            } elseif ($resource === 'group' && (isset($native['targeting']) || $geo !== null)) {
                $targeting = array_replace($before['targeting'] ?? [], $native['targeting'] ?? []);
                $native['targeting'] = $geo !== null ? MetaLocations::edit($geo, $targeting) : $targeting;
            }
            $data = array_replace($data, $native);
        }

        return ['native' => $data, 'values' => $values];
    }

    private function unchanged(mixed $value, ?string $current, mixed $type): bool
    {
        if (! is_string($value) || $current === null) {
            return false;
        }

        return $this->isMoney($type) && is_numeric($value) && is_numeric($current)
            ? $this->toUnits($value, 6) === $this->toUnits($current, 6)
            : str_replace("\r\n", "\n", $value) === $current;
    }

    private function nativeValue(string $value, mixed $type, AdvertisingAccount $account, ?array $currency, string $key): mixed
    {
        return match (true) {
            $type === 'meta-money' => $this->toUnits($value, $currency['decimals']),
            $type === 'micros-money' => $this->toUnits($value, 6),
            in_array($type, ['integer', 'age'], true) => (int) $value,
            in_array($type, ['number', 'major-money'], true) => (float) $value,
            $type === 'boolean' => $value === '1',
            $type === 'meta-date' => \Carbon\CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, config('app.timezone'))->toIso8601String(),
            $type === 'urls' => $this->urls($value, $key),
            is_string($type) && str_starts_with($type, 'reference:') => $this->reference(substr($type, 10), $value, $account),
            default => $value,
        };
    }

    private function validateMoney(string $field, string $value, ?array $currency, string $platform): void
    {
        if (! $currency) {
            throw ValidationException::withMessages(['values.'.$field => 'Recarga el formulario para consultar la moneda de la cuenta.']);
        }
        if ($platform === 'google' && (int) $this->toUnits($value, 6) % $currency['increment'] !== 0) {
            throw ValidationException::withMessages(['values.'.$field => 'El importe debe respetar la unidad de '.$currency['code'].'.']);
        }
    }

    private function toUnits(string $value, int $decimals): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ltrim($whole.str_pad($fraction, $decimals, '0'), '0') ?: '0';
    }

    public static function fromUnits(string $value, int $decimals): string
    {
        if ($decimals === 0) {
            return $value;
        }
        $value = str_pad($value, $decimals + 1, '0', STR_PAD_LEFT);

        return rtrim(rtrim(substr($value, 0, -$decimals).'.'.substr($value, -$decimals), '0'), '.');
    }

    private function urls(string $value, string $key): array
    {
        $urls = preg_split('/\s*\R\s*/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if (count($urls) > 20 || Validator::make(['urls' => $urls], ['urls.*' => 'url:http,https|max:2048'])->fails()) {
            throw ValidationException::withMessages(['values.'.$key => 'Ingresa hasta 20 URL válidas, una por línea.']);
        }

        return $urls;
    }

    private function reference(string $collection, string $id, AdvertisingAccount $account): string
    {
        $prefix = in_array($collection, ['geoTargetConstants', 'languageConstants'], true) ? '' : 'customers/'.$account->id.'/';

        return $prefix.$collection.'/'.$id;
    }

    private function objects(array $fields): array
    {
        return array_map(fn ($value) => is_array($value) && ! array_is_list($value) ? (object) $this->objects($value) : $value, $fields);
    }

    private function metaBidStrategies(): array
    {
        return [
            'LOWEST_COST_WITHOUT_CAP' => 'Mayor volumen (puja automática)', 'COST_CAP' => 'Objetivo de costo por resultado',
            'LOWEST_COST_WITH_BID_CAP' => 'Límite de puja', 'LOWEST_COST_WITH_MIN_ROAS' => 'Objetivo de ROAS',
        ];
    }

    private function assetTypes(): array
    {
        return [
            'HEADLINE' => 'Título', 'LONG_HEADLINE' => 'Título largo', 'DESCRIPTION' => 'Descripción', 'MARKETING_IMAGE' => 'Imagen horizontal',
            'SQUARE_MARKETING_IMAGE' => 'Imagen cuadrada', 'PORTRAIT_MARKETING_IMAGE' => 'Imagen vertical', 'BUSINESS_NAME' => 'Nombre del negocio',
            'LOGO' => 'Logotipo', 'LANDSCAPE_LOGO' => 'Logotipo horizontal', 'YOUTUBE_VIDEO' => 'Video de YouTube',
            'SITELINK' => 'Enlace de sitio', 'CALLOUT' => 'Texto destacado', 'STRUCTURED_SNIPPET' => 'Fragmento estructurado',
            'CALL' => 'Llamada', 'LEAD_FORM' => 'Formulario de clientes potenciales', 'PROMOTION' => 'Promoción', 'PRICE' => 'Precio',
        ];
    }

    private function assetGroupFields(): array
    {
        $types = array_intersect_key($this->assetTypes(), array_flip(['HEADLINE', 'LONG_HEADLINE', 'DESCRIPTION', 'MARKETING_IMAGE', 'SQUARE_MARKETING_IMAGE', 'PORTRAIT_MARKETING_IMAGE', 'BUSINESS_NAME', 'LOGO', 'LANDSCAPE_LOGO', 'YOUTUBE_VIDEO']));
        $fields = [];
        foreach ($types as $type => $label) {
            $fields['link_'.$type] = [$label.' · IDs de recursos (uno por línea)', 'textarea'];
        }
        $fields['search_themes'] = ['Temas de búsqueda (uno por línea)', 'textarea'];

        return $fields;
    }

    private function addAssetGroupChildren(array &$values, array &$native, AdvertisingAccount $account): void
    {
        foreach ($this->assetGroupFields() as $key => $_) {
            if (! isset($values[$key])) {
                continue;
            }
            $items = preg_split('/\s*\R\s*/u', $values[$key], -1, PREG_SPLIT_NO_EMPTY);
            unset($values[$key]);
            if ($key === 'search_themes') {
                $native['signals'] = array_map(fn ($text) => ['searchTheme' => ['text' => $text]], $items);
                continue;
            }
            if (array_filter($items, fn ($id) => ! preg_match('/^\d{1,25}$/D', $id)) !== []) {
                throw ValidationException::withMessages(['values.'.$key => 'Ingresa un ID numérico por línea.']);
            }
            foreach (array_unique($items) as $id) {
                $native['links'][] = ['asset' => $this->reference('assets', $id, $account), 'fieldType' => substr($key, 5)];
            }
        }
    }

    public function example(string $platform, string $resource): string
    {
        $example = $platform === 'meta' ? match ($resource) {
            'campaign' => ['special_ad_categories' => [], 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP'],
            'group' => ['targeting' => ['geo_locations' => ['countries' => ['CO']]], 'promoted_object' => ['page_id' => '123456789']],
            'ad' => ['creative' => ['creative_id' => '123456789']],
            'creative' => ['object_story_spec' => ['page_id' => '123456789', 'link_data' => ['link' => 'https://example.com/landing', 'message' => 'Texto del anuncio']]],
            'form' => ['questions' => [['type' => 'FULL_NAME'], ['type' => 'EMAIL']], 'locale' => 'ES_LA', 'is_optimized_for_quality' => true],
            'image' => (object) [],
            'video' => ['file_url' => 'https://example.com/anuncio.mp4'],
        } : match ($resource) {
            'campaign' => ['networkSettings' => ['targetGoogleSearch' => true], 'maximizeConversions' => (object) []],
            'group' => ['cpcBidMicros' => '1000000'],
            'ad' => ['finalUrls' => ['https://example.com/landing'], 'responsiveSearchAd' => ['headlines' => [['text' => 'Título 1'], ['text' => 'Título 2'], ['text' => 'Título 3']], 'descriptions' => [['text' => 'Descripción 1'], ['text' => 'Descripción 2']]]],
            'asset-group' => ['links' => [['asset' => 'customers/CUENTA/assets/123', 'fieldType' => 'HEADLINE']], 'signals' => [['searchTheme' => ['text' => 'Tema de búsqueda']]]],
            'asset' => ['textAsset' => ['text' => 'Título del anuncio']],
            'campaign-asset' => ['asset' => 'customers/CUENTA/assets/123', 'fieldType' => 'LEAD_FORM'],
            'group-asset' => ['asset' => 'customers/CUENTA/assets/123', 'fieldType' => 'SITELINK'],
            'asset-group-asset' => ['asset' => 'customers/CUENTA/assets/123', 'fieldType' => 'HEADLINE'],
            'asset-group-signal' => ['searchTheme' => ['text' => 'Tema de búsqueda']],
            'campaign-criterion' => ['location' => ['geoTargetConstant' => 'geoTargetConstants/2170']],
            'group-criterion' => ['keyword' => ['text' => 'palabra clave', 'matchType' => 'EXACT']],
            'conversion-goal' => ['biddable' => true],
            'conversion-config' => ['goalConfigLevel' => 'CAMPAIGN'],
            'conversion' => ['countingType' => 'ONE_PER_CLICK', 'primaryForGoal' => true],
        };

        return json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function decode(?string $advanced): array
    {
        if (blank($advanced)) {
            return [];
        }

        try {
            $data = json_decode($advanced, false, 24, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if ($data instanceof \stdClass) {
                return get_object_vars($data);
            }
        } catch (JsonException) {
        }

        throw ValidationException::withMessages(['advanced' => 'Escribe un objeto JSON válido.']);
    }
}
