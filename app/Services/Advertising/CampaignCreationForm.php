<?php

namespace App\Services\Advertising;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampaignCreationForm
{
    private const BOOLEAN = ['1' => 'Sí', '0' => 'No'];

    private const APP_GOALS = [
        'OPTIMIZE_INSTALLS_WITHOUT_TARGET_INSTALL_COST' => ['Maximizar instalaciones', 'maximizeConversions'],
        'OPTIMIZE_INSTALLS_TARGET_INSTALL_COST' => ['Instalaciones con costo objetivo', 'targetCpa'],
        'OPTIMIZE_IN_APP_CONVERSIONS_TARGET_INSTALL_COST' => ['Instalaciones con acciones en la app y costo objetivo', 'targetCpa'],
        'OPTIMIZE_IN_APP_CONVERSIONS_TARGET_CONVERSION_COST' => ['Acciones en la app con CPA objetivo', 'targetCpa'],
        'OPTIMIZE_IN_APP_CONVERSIONS_WITHOUT_TARGET_CPA' => ['Maximizar acciones en la app', 'maximizeConversions'],
        'OPTIMIZE_RETURN_ON_ADVERTISING_SPEND' => ['Valor de acciones en la app con ROAS objetivo', 'targetRoas'],
        'OPTIMIZE_TOTAL_VALUE_WITHOUT_TARGET_ROAS' => ['Maximizar el valor de acciones en la app', 'maximizeConversionValue'],
        'OPTIMIZE_PRE_REGISTRATION_CONVERSION_VOLUME' => ['Prerregistros con costo objetivo', 'targetCpa'],
    ];

    public function __construct(private CampaignAccountCatalog $catalog) {}

    public function viewData(AdvertisingAccount $account): array
    {
        $catalog = $this->catalog->load($account);

        return [
            'sections' => $this->sections($account, $catalog),
            'currency' => $catalog['currency'],
            'currencySignature' => $catalog['currency'] ? $this->currencySignature($account, $catalog['currency']) : null,
            'currencyWarning' => $catalog['warnings']['currency'] ?? null,
        ];
    }

    public function payload(AdvertisingAccount $account, array $inputs, ?array $expectedCurrency = null, bool $publishing = false, ?string $currencySignature = null): array
    {
        $catalog = $this->catalog->load($account, $inputs, $publishing);
        $currency = $catalog['currency'];
        if ($currency === null) {
            $this->invalid('amount', $catalog['warnings']['currency']);
        }
        if (($expectedCurrency !== null && $currency !== $expectedCurrency)
            || ($currencySignature !== null && ! hash_equals($this->currencySignature($account, $currency), $currencySignature))) {
            $this->invalid('amount', 'Cambió la moneda o la unidad de la cuenta. Abre un formulario nuevo antes de enviar la campaña.');
        }
        if ($publishing && $expectedCurrency === null && $account->platform === 'meta') {
            $inputs = $this->normalizePreviouslyQueuedMeta($inputs, $currency['decimals']);
        }

        $rules = [];
        $labels = [];
        $messages = [
            'campaign.pixel_id.in' => $catalog['warnings']['pixels'] ?? 'El dataset debe estar asignado al cliente y disponible en esta cuenta.',
            'campaign.page_id.in' => $catalog['warnings']['pages'] ?? 'La página debe estar vinculada al cliente y disponible para esta cuenta.',
            'campaign.label_ids.*.in' => $catalog['warnings']['labels'] ?? 'Las etiquetas deben pertenecer a la cuenta seleccionada.',
        ];
        foreach ($this->sections($account, $catalog) as $fields) {
            foreach ($fields as $key => $field) {
                $path = 'campaign.'.$key;
                $labels[$path] = mb_strtolower($field['label']);
                if (in_array($field['type'], ['money', 'percent'], true) && is_string($inputs[$key] ?? null)
                    && preg_match('/^\d+,\d+$/D', $inputs[$key])) {
                    $inputs[$key] = str_replace(',', '.', $inputs[$key]);
                }
                if (! $this->visible($field, $inputs)) {
                    $rules[$path] = 'exclude';
                    continue;
                }

                $options = $this->availableOptions($field, $inputs);
                $rules[$path] = ['bail', $field['required'] ? 'required' : 'nullable', ...match ($field['type']) {
                    'select' => ['string', Rule::in(array_keys($options))],
                    'multiple' => ['array', 'list', 'max:50'],
                    'date' => ['date_format:Y-m-d'],
                    'datetime-local' => ['date_format:Y-m-d\TH:i'],
                    'money' => $this->moneyRules($account, $currency),
                    'percent' => ['numeric', 'gt:0', 'max:100000'],
                    'id' => ['string', 'regex:/^[1-9]\d{0,18}$/D'],
                    'ids' => ['string', 'max:600', 'regex:/^\s*[1-9]\d{0,18}(?:[\s,]+[1-9]\d{0,18})*\s*$/D'],
                    'url' => ['string', 'max:2048', 'url:http,https'],
                    default => ['string', 'max:'.($key === 'name' ? 120 : 2048)],
                }];
                if ($field['type'] === 'multiple') {
                    $rules[$path.'.*'] = ['required', 'string', 'distinct', Rule::in(array_keys($options))];
                    $labels[$path.'.*'] = $labels[$path];
                }
                if ($field['type'] === 'money') {
                    $messages[$path.'.regex'] = 'Ingresa un importe válido en '.$currency['code'].'. '.$this->currencyHelp($currency);
                }
            }
        }
        $data = Validator::make(['campaign' => $inputs], $rules, $messages, $labels)->validate()['campaign'] ?? [];
        if (isset($data['start'], $data['end']) && ($data['end'] < $data['start'] || ($account->platform === 'meta' && $data['end'] === $data['start']))) {
            $this->invalid('end', 'La fecha de fin debe ser posterior al inicio.');
        }

        $payload = $account->platform === 'meta' ? $this->metaPayload($data, $currency) : $this->googlePayload($data, $account);

        return $payload + ['currency' => $currency];
    }

    private function sections(AdvertisingAccount $account, array $catalog): array
    {
        return $account->platform === 'meta' ? $this->metaFields($catalog) : $this->googleFields($catalog['currency']);
    }

    private function metaFields(array $catalog): array
    {
        $categories = [
            'NONE' => 'Ninguna', 'HOUSING' => 'Vivienda', 'EMPLOYMENT' => 'Empleo',
            'FINANCIAL_PRODUCTS_SERVICES' => 'Productos y servicios financieros', 'CREDIT' => 'Crédito',
            'ISSUES_ELECTIONS_POLITICS' => 'Temas sociales, elecciones o política',
            'ONLINE_GAMBLING_AND_GAMING' => 'Juegos de azar y apuestas en línea',
        ];
        $auction = ['buying_type' => ['AUCTION']];
        $campaignBudget = ['budget_level' => ['daily', 'total']];
        $products = ['objective' => ['OUTCOME_SALES']];
        $app = ['objective' => ['OUTCOME_APP_PROMOTION']];
        $conversions = ['objective' => ['OUTCOME_LEADS', 'OUTCOME_SALES']];

        return [
            'Configuración de la campaña' => [
                'name' => $this->field('Nombre de la campaña', required: true),
                'objective' => $this->field('Objetivo', 'select', [
                    'OUTCOME_AWARENESS' => 'Reconocimiento', 'OUTCOME_TRAFFIC' => 'Tráfico',
                    'OUTCOME_ENGAGEMENT' => 'Interacción', 'OUTCOME_LEADS' => 'Clientes potenciales',
                    'OUTCOME_APP_PROMOTION' => 'Promoción de la app', 'OUTCOME_SALES' => 'Ventas',
                ], required: true),
                'buying_type' => $this->field('Tipo de compra', 'select', ['AUCTION' => 'Subasta', 'RESERVED' => 'Reserva'], required: true, default: 'AUCTION', help: 'La reserva requiere disponibilidad y configuración de alcance y frecuencia en Meta.'),
                'categories' => $this->field('Categorías de anuncios especiales', 'multiple', $categories, required: true, help: 'Selecciona «Ninguna» o marca todas las categorías aplicables.'),
                'countries' => $this->field('Países de la categoría especial', 'multiple', $this->metaCountries(), when: ['categories' => array_keys(array_diff_key($categories, ['NONE' => true]))]),
            ],
            'Presupuesto y calendario' => [
                'budget_level' => $this->field('Presupuesto', 'select', ['adset' => 'Por conjunto de anuncios', 'daily' => 'Diario de la campaña', 'total' => 'Total de la campaña'], required: true, default: 'adset'),
                'amount' => $this->moneyField('Importe del presupuesto', $catalog['currency'], when: $campaignBudget, required: true),
                'share_budget' => $this->field('Compartir presupuesto entre conjuntos', 'select', self::BOOLEAN, when: $auction + ['budget_level' => ['adset']], default: '0'),
                'bid_strategy' => $this->field('Estrategia de puja', 'select', [
                    'LOWEST_COST_WITHOUT_CAP' => 'Mayor volumen (puja automática)', 'COST_CAP' => 'Objetivo de costo por resultado',
                    'LOWEST_COST_WITH_BID_CAP' => 'Límite de puja', 'LOWEST_COST_WITH_MIN_ROAS' => 'Objetivo de ROAS',
                ], when: $auction + $campaignBudget, help: 'Los límites o metas específicos se configuran en cada conjunto de anuncios.'),
                'spend_cap' => $this->moneyField('Límite de gasto', $catalog['currency'], when: $auction),
                'start' => $this->field('Inicio', 'datetime-local', help: 'Zona horaria: '.config('app.timezone')),
                'end' => $this->field('Fin', 'datetime-local', help: 'Zona horaria: '.config('app.timezone')),
            ],
            'Recursos de la campaña' => [
                'catalog_id' => $this->field('ID del catálogo de productos', 'id', when: $products),
                'pixel_id' => $this->field('Píxel o conjunto de datos', 'select', $catalog['pixels'], when: $conversions, help: $catalog['warnings']['pixels'] ?? null),
                'conversion_event' => $this->field('Evento de conversión', 'select', [
                    'LEAD' => 'Cliente potencial', 'COMPLETE_REGISTRATION' => 'Registro completado', 'CONTACT' => 'Contacto',
                    'SUBMIT_APPLICATION' => 'Solicitud enviada', 'SCHEDULE' => 'Cita programada', 'PURCHASE' => 'Compra',
                    'ADD_TO_CART' => 'Añadir al carrito', 'INITIATED_CHECKOUT' => 'Inicio de pago', 'SUBSCRIBE' => 'Suscripción',
                ], when: $conversions, help: 'Úsalo cuando el objetivo permita elegir un píxel a nivel campaña. También puedes configurar la conversión en el conjunto de anuncios.'),
                'app_id' => $this->field('ID de la aplicación en Meta', 'id', when: $app),
                'store_url' => $this->field('URL de la aplicación en la tienda', 'url', when: $app),
                'page_id' => $this->field('Página promocionada', 'select', $catalog['pages'], help: $catalog['warnings']['pages'] ?? null),
                'label_ids' => $this->field('Etiquetas de la cuenta', 'multiple', $catalog['labels'], help: $catalog['warnings']['labels'] ?? null),
            ],
        ];
    }

    private function googleFields(?array $currency): array
    {
        $total = ['SEARCH', 'SHOPPING', 'DEMAND_GEN', 'PERFORMANCE_MAX'];
        $app = ['channel' => ['MULTI_CHANNEL']];
        $pmax = ['channel' => ['PERFORMANCE_MAX']];
        $appGoal = ['app_goal' => array_keys(array_filter(self::APP_GOALS, fn ($goal) => $goal[1] === 'targetCpa'))];
        $strategies = [
            'targetSpend' => ['Maximizar clics', ['SEARCH', 'DEMAND_GEN', 'SHOPPING']],
            'manualCpc' => ['CPC manual', ['SEARCH', 'DISPLAY', 'SHOPPING', 'HOTEL']],
            'maximizeConversions' => ['Maximizar conversiones', ['SEARCH', 'DISPLAY', 'DEMAND_GEN', 'PERFORMANCE_MAX']],
            'maximizeConversionValue' => ['Maximizar el valor de las conversiones', ['SEARCH', 'DISPLAY', 'DEMAND_GEN', 'PERFORMANCE_MAX']],
            'targetRoas' => ['ROAS objetivo', ['SHOPPING', 'HOTEL']],
            'targetImpressionShare' => ['Cuota de impresiones objetivo', ['SEARCH']],
            'percentCpc' => ['CPC porcentual', ['HOTEL']],
            'portfolio' => ['Estrategia de cartera existente', ['SEARCH', 'DISPLAY', 'SHOPPING']],
        ];
        $appGoals = array_map(fn ($goal) => $goal[0], self::APP_GOALS);
        $engagement = array_intersect_key($appGoals, array_flip(['OPTIMIZE_IN_APP_CONVERSIONS_TARGET_CONVERSION_COST', 'OPTIMIZE_RETURN_ON_ADVERTISING_SPEND']));
        $preRegistration = array_intersect_key($appGoals, ['OPTIMIZE_PRE_REGISTRATION_CONVERSION_VOLUME' => true]);

        return [
            'Configuración de la campaña' => [
                'name' => $this->field('Nombre de la campaña', required: true),
                'channel' => $this->field('Tipo de campaña', 'select', [
                    'SEARCH' => 'Búsqueda', 'DISPLAY' => 'Display', 'SHOPPING' => 'Shopping',
                    'DEMAND_GEN' => 'Generación de demanda', 'PERFORMANCE_MAX' => 'Máximo rendimiento',
                    'MULTI_CHANNEL' => 'Aplicaciones', 'HOTEL' => 'Hoteles',
                ], required: true, help: 'Para Video o Servicios Locales tradicionales, abre Google Ads.'),
                'political' => $this->field('Publicidad política en la Unión Europea', 'select', [
                    'DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING' => 'No contiene publicidad política',
                    'CONTAINS_EU_POLITICAL_ADVERTISING' => 'Contiene publicidad política',
                ], required: true),
            ],
            'Presupuesto y puja' => [
                'budget_level' => $this->field('Tipo de presupuesto', 'select', ['daily' => 'Promedio diario', 'total' => 'Total de la campaña', 'existing' => 'Usar un presupuesto existente'], required: true, default: 'daily', filter: ['channel', ['total' => $total, 'existing' => ['SEARCH', 'DISPLAY', 'SHOPPING']]]),
                'amount' => $this->moneyField('Importe del presupuesto', $currency, when: ['budget_level' => ['daily', 'total']], required: true),
                'existing_budget_id' => $this->field('ID del presupuesto de esta cuenta', 'id', when: ['budget_level' => ['existing']], required: true),
                'bidding' => $this->field('Estrategia de puja', 'select', array_map(fn ($strategy) => $strategy[0], $strategies), when: ['channel' => ['SEARCH', 'DISPLAY', 'SHOPPING', 'DEMAND_GEN', 'PERFORMANCE_MAX', 'HOTEL']], required: true, filter: ['channel', array_map(fn ($strategy) => $strategy[1], $strategies)]),
                'portfolio_id' => $this->field('ID de la estrategia de cartera', 'id', when: ['bidding' => ['portfolio']], required: true),
                'target_cpa' => $this->moneyField('Costo objetivo por conversión', $currency, when: ['bidding' => ['maximizeConversions']]),
                'target_roas' => $this->field('ROAS objetivo (%)', 'percent', when: ['bidding' => ['maximizeConversionValue', 'targetRoas']], help: 'Por ejemplo, 300 representa 300 %.'),
                'max_cpc' => $this->moneyField('Límite de CPC', $currency, when: ['bidding' => ['targetSpend', 'targetImpressionShare', 'percentCpc']]),
                'impression_location' => $this->field('Ubicación de las impresiones', 'select', ['ANYWHERE_ON_PAGE' => 'En cualquier parte de la página', 'TOP_OF_PAGE' => 'Parte superior', 'ABSOLUTE_TOP_OF_PAGE' => 'Primera posición'], when: ['bidding' => ['targetImpressionShare']], required: true),
                'impression_share' => $this->field('Cuota de impresiones (%)', 'percent', when: ['bidding' => ['targetImpressionShare']], required: true),
                'start' => $this->field('Fecha de inicio', 'date'),
                'end' => $this->field('Fecha de fin', 'date'),
            ],
            'Redes y recursos' => [
                'search_partners' => $this->field('Incluir partners de búsqueda', 'select', self::BOOLEAN, when: ['channel' => ['SEARCH']]),
                'display_network' => $this->field('Incluir la Red de Display', 'select', self::BOOLEAN, when: ['channel' => ['SEARCH']]),
                'merchant_id' => $this->field('ID de Merchant Center vinculado', 'id', when: ['channel' => ['SHOPPING', 'PERFORMANCE_MAX', 'DEMAND_GEN']]),
                'feed_label' => $this->field('Etiqueta del feed', when: ['channel' => ['SHOPPING', 'PERFORMANCE_MAX', 'DEMAND_GEN']]),
                'shopping_priority' => $this->field('Prioridad de Shopping', 'select', ['0' => 'Baja', '1' => 'Media', '2' => 'Alta'], when: ['channel' => ['SHOPPING']], required: true, default: '0'),
                'hotel_center_id' => $this->field('ID de Hotel Center vinculado', 'id', when: ['channel' => ['HOTEL']], required: true),
                'url_expansion' => $this->field('Expansión de URL final', 'select', self::BOOLEAN, when: $pmax),
                'brand_guidelines' => $this->field('Directrices de marca', 'select', ['0' => 'Crear sin directrices', '1' => 'Vincular recursos de marca'], when: $pmax, required: true, default: '0'),
                'business_name_asset' => $this->field('ID del recurso con el nombre de la empresa', 'id', when: $pmax + ['brand_guidelines' => ['1']], required: true),
                'logo_asset' => $this->field('ID del recurso con el logotipo', 'id', when: $pmax + ['brand_guidelines' => ['1']], required: true),
                'app_subtype' => $this->field('Tipo de campaña de app', 'select', ['APP_CAMPAIGN' => 'Instalaciones', 'APP_CAMPAIGN_FOR_ENGAGEMENT' => 'Interacción', 'APP_CAMPAIGN_FOR_PRE_REGISTRATION' => 'Prerregistro'], when: $app, required: true),
                'app_store' => $this->field('Tienda de la aplicación', 'select', ['GOOGLE_APP_STORE' => 'Google Play', 'APPLE_APP_STORE' => 'App Store'], when: $app, required: true),
                'app_id' => $this->field('Nombre del paquete o ID de App Store', when: $app, required: true),
                'app_goal' => $this->field('Objetivo de la campaña de app', 'select', $appGoals, when: $app, required: true, filter: ['app_subtype', $this->optionsBySelection([
                    'APP_CAMPAIGN' => array_diff_key($appGoals, $preRegistration), 'APP_CAMPAIGN_FOR_ENGAGEMENT' => $engagement, 'APP_CAMPAIGN_FOR_PRE_REGISTRATION' => $preRegistration,
                ])]),
                'app_target_cpa' => $this->moneyField('Costo objetivo', $currency, when: $app + $appGoal, required: true),
                'app_target_roas' => $this->field('ROAS objetivo (%)', 'percent', when: $app + ['app_goal' => ['OPTIMIZE_RETURN_ON_ADVERTISING_SPEND']], required: true),
                'app_conversion_ids' => $this->field('IDs de acciones de conversión de la app', 'ids', when: $app + ['app_subtype' => ['APP_CAMPAIGN', 'APP_CAMPAIGN_FOR_ENGAGEMENT']], help: 'Separa varios IDs con comas.'),
            ],
            'Seguimiento' => [
                'trackingUrlTemplate' => $this->field('Plantilla de seguimiento', help: 'Puede incluir parámetros como {lpurl}.'),
                'finalUrlSuffix' => $this->field('Sufijo de URL final'),
            ],
        ];
    }

    private function metaPayload(array $data, array $currency): array
    {
        if (in_array('NONE', $data['categories'], true) && count($data['categories']) > 1) {
            $this->invalid('categories', '«Ninguna» no se puede combinar con otras categorías.');
        }
        if ($data['budget_level'] === 'total' && ! isset($data['end'])) {
            $this->invalid('end', 'Indica la fecha de fin para el presupuesto total.');
        }
        if (isset($data['conversion_event']) && ! isset($data['pixel_id'])) {
            $this->invalid('pixel_id', 'Indica el píxel o dataset que recibe este evento.');
        }
        $native = [
            'name' => $data['name'], 'objective' => $data['objective'], 'buying_type' => $data['buying_type'],
            'special_ad_categories' => $data['categories'] === ['NONE'] ? [] : $data['categories'],
        ];
        if (! empty($data['countries'])) {
            $native['special_ad_category_country'] = $data['countries'];
        }
        if ($data['budget_level'] !== 'adset') {
            $native[$data['budget_level'] === 'daily' ? 'daily_budget' : 'lifetime_budget'] = $this->units($data['amount'], $currency['decimals']);
        } elseif ($data['buying_type'] === 'AUCTION') {
            $native['is_adset_budget_sharing_enabled'] = ($data['share_budget'] ?? '0') === '1';
        }
        if (isset($data['bid_strategy'])) {
            $native['bid_strategy'] = $data['bid_strategy'];
        }
        if (isset($data['spend_cap'])) {
            $native['spend_cap'] = $this->units($data['spend_cap'], $currency['decimals']);
        }
        foreach (['start' => 'start_time', 'end' => 'stop_time'] as $field => $key) {
            if (isset($data[$field])) {
                $native[$key] = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data[$field], config('app.timezone'))->toIso8601String();
            }
        }
        $promoted = array_filter([
            'product_catalog_id' => $data['catalog_id'] ?? null, 'application_id' => $data['app_id'] ?? null,
            'object_store_url' => $data['store_url'] ?? null, 'page_id' => $data['page_id'] ?? null,
            'pixel_id' => $data['pixel_id'] ?? null, 'custom_event_type' => $data['conversion_event'] ?? null,
        ]);
        if ($promoted !== []) {
            $native['promoted_object'] = $promoted;
        }
        if (isset($data['label_ids'])) {
            $native['adlabels'] = array_map(fn ($id) => ['id' => $id], $data['label_ids']);
        }

        return ['native' => $native, 'values' => []];
    }

    private function googlePayload(array $data, AdvertisingAccount $account): array
    {
        $channel = $data['channel'];
        $total = $data['budget_level'] === 'total';
        if ($total && ! isset($data['start'], $data['end'])) {
            $this->invalid(! isset($data['start']) ? 'start' : 'end', 'El presupuesto total necesita una fecha de inicio y una de fin.');
        }
        $native = [
            'name' => $data['name'], 'advertisingChannelType' => $channel, 'containsEuPoliticalAdvertising' => $data['political'],
        ];
        if ($data['budget_level'] === 'existing') {
            $native['campaignBudget'] = "customers/{$account->id}/campaignBudgets/{$data['existing_budget_id']}";
        } else {
            $amount = $this->micros($data['amount']);
            $native['budgetSettings'] = $total ? ['period' => 'CUSTOM_PERIOD', 'totalAmountMicros' => $amount] : ['amountMicros' => $amount];
        }
        foreach (['start' => ['startDateTime', '00:00:00'], 'end' => ['endDateTime', '23:59:59']] as $field => [$key, $time]) {
            if (isset($data[$field])) {
                $native[$key] = $data[$field].' '.$time;
            }
        }
        foreach (['trackingUrlTemplate', 'finalUrlSuffix'] as $key) {
            if (isset($data[$key])) {
                $native[$key] = $data[$key];
            }
        }

        if ($channel === 'MULTI_CHANNEL') {
            $this->applyAppSettings($native, $data, $account);
        } elseif ($data['bidding'] === 'portfolio') {
            $native['biddingStrategy'] = "customers/{$account->id}/biddingStrategies/{$data['portfolio_id']}";
        } else {
            $native[$data['bidding']] = (object) $this->googleBid($data);
        }
        if ($channel === 'SEARCH') {
            $native['networkSettings'] = [
                'targetGoogleSearch' => true, 'targetSearchNetwork' => ($data['search_partners'] ?? '0') === '1',
                'targetContentNetwork' => ($data['display_network'] ?? '0') === '1',
            ];
        } elseif ($channel === 'DISPLAY') {
            $native['networkSettings'] = ['targetContentNetwork' => true];
        } elseif ($channel === 'HOTEL') {
            $native['hotelSetting'] = ['hotelCenterId' => $data['hotel_center_id']];
        }

        if ($channel === 'SHOPPING' && ! isset($data['merchant_id'])) {
            $this->invalid('merchant_id', 'Ingresa el ID de Merchant Center para crear una campaña de Shopping.');
        }
        if (isset($data['feed_label']) && (! isset($data['merchant_id']) || ! preg_match('/^[A-Z0-9_-]{1,20}$/D', $data['feed_label']))) {
            $this->invalid('feed_label', 'Vincula Merchant Center e ingresa hasta 20 letras mayúsculas, números, guiones o guiones bajos.');
        }
        if (isset($data['merchant_id'])) {
            $native['shoppingSetting'] = ['merchantId' => $data['merchant_id']];
            if (isset($data['shopping_priority'])) {
                $native['shoppingSetting']['campaignPriority'] = (int) $data['shopping_priority'];
            }
            if (isset($data['feed_label'])) {
                $native['shoppingSetting']['feedLabel'] = $data['feed_label'];
            }
        }

        $assets = [];
        if ($channel === 'PERFORMANCE_MAX') {
            if (isset($data['url_expansion'])) {
                $native['urlExpansionOptOut'] = $data['url_expansion'] === '0';
            }
            $native['brandGuidelinesEnabled'] = $data['brand_guidelines'] === '1';
            if ($native['brandGuidelinesEnabled']) {
                $assets = ['BUSINESS_NAME' => $data['business_name_asset'], 'LOGO' => $data['logo_asset']];
            }
        }

        return ['native' => $native, 'values' => [], 'brand_assets' => $assets];
    }

    private function googleBid(array $data): array
    {
        $mode = $data['bidding'];
        if ($mode === 'targetRoas' && ! isset($data['target_roas'])) {
            $this->invalid('target_roas', 'Ingresa el ROAS objetivo.');
        }
        if ($mode === 'targetImpressionShare' && (! isset($data['max_cpc']) || $data['impression_share'] > 100)) {
            $this->invalid(! isset($data['max_cpc']) ? 'max_cpc' : 'impression_share', 'Indica un límite de CPC y una cuota de impresiones de hasta 100 %.');
        }

        $bid = match ($mode) {
            'targetSpend', 'percentCpc', 'targetImpressionShare' => isset($data['max_cpc']) ? ['cpcBidCeilingMicros' => $this->micros($data['max_cpc'])] : [],
            'maximizeConversions' => isset($data['target_cpa']) ? ['targetCpaMicros' => $this->micros($data['target_cpa'])] : [],
            'maximizeConversionValue', 'targetRoas' => isset($data['target_roas']) ? ['targetRoas' => (float) $data['target_roas'] / 100] : [],
            default => [],
        };
        if ($mode === 'targetImpressionShare') {
            $bid += ['location' => $data['impression_location'], 'locationFractionMicros' => (string) round((float) $data['impression_share'] * 10000)];
        }

        return $bid;
    }

    private function applyAppSettings(array &$native, array $data, AdvertisingAccount $account): void
    {
        $goal = $data['app_goal'];
        $subtype = $data['app_subtype'];
        $store = $data['app_store'];
        if ($subtype === 'APP_CAMPAIGN_FOR_PRE_REGISTRATION' && $store !== 'GOOGLE_APP_STORE') {
            $this->invalid('app_store', 'Los prerregistros requieren Google Play.');
        }
        if ($store === 'APPLE_APP_STORE' ? ! ctype_digit($data['app_id']) : ! preg_match('/^[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*)+$/D', $data['app_id'])) {
            $this->invalid('app_id', 'Ingresa el identificador correspondiente a la tienda seleccionada.');
        }
        $native['advertisingChannelSubType'] = $subtype;
        $native['appCampaignSetting'] = ['appStore' => $store, 'appId' => $data['app_id'], 'biddingStrategyGoalType' => $goal];
        $strategy = self::APP_GOALS[$goal][1];
        $native[$strategy] = (object) match ($strategy) {
            'targetCpa' => ['targetCpaMicros' => $this->micros($data['app_target_cpa'])],
            'targetRoas' => ['targetRoas' => (float) $data['app_target_roas'] / 100],
            default => [],
        };
        if ($subtype === 'APP_CAMPAIGN_FOR_PRE_REGISTRATION') {
            $native['optimizationGoalSetting'] = ['optimizationGoalTypes' => ['APP_PRE_REGISTRATION']];
        } elseif (isset($data['app_conversion_ids'])) {
            $native['selectiveOptimization'] = ['conversionActions' => array_map(fn ($id) => "customers/{$account->id}/conversionActions/{$id}", $this->ids($data['app_conversion_ids']))];
        } elseif (! in_array($goal, ['OPTIMIZE_INSTALLS_WITHOUT_TARGET_INSTALL_COST', 'OPTIMIZE_INSTALLS_TARGET_INSTALL_COST'], true)) {
            $this->invalid('app_conversion_ids', 'Este objetivo necesita al menos una acción de conversión de la app.');
        }
    }

    private function field(string $label, string $type = 'text', array $options = [], array $when = [], bool $required = false, mixed $default = null, ?string $help = null, ?array $filter = null): array
    {
        return compact('label', 'type', 'options', 'when', 'required', 'default', 'help', 'filter');
    }

    private function visible(array $field, array $inputs): bool
    {
        foreach ($field['when'] as $key => $allowed) {
            $selected = array_filter((array) ($inputs[$key] ?? []), 'is_string');
            if (array_intersect($selected, $allowed) === []) {
                return false;
            }
        }

        return true;
    }

    private function availableOptions(array $field, array $inputs): array
    {
        if (! $field['filter']) {
            return $field['options'];
        }
        [$key, $allowed] = $field['filter'];

        return array_filter($field['options'], fn ($option) => ! isset($allowed[$option]) || in_array($inputs[$key] ?? null, $allowed[$option], true), ARRAY_FILTER_USE_KEY);
    }

    private function optionsBySelection(array $selections): array
    {
        $options = [];
        foreach ($selections as $key => $allowed) {
            foreach (array_keys($allowed) as $option) {
                $options[$option][] = $key;
            }
        }

        return $options;
    }

    private function micros(string $amount): string
    {
        return $this->units($amount, 6);
    }

    private function units(string $amount, int $places): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ltrim($whole.str_pad($fraction, $places, '0'), '0') ?: '0';
    }

    private function moneyRules(AdvertisingAccount $account, array $currency): array
    {
        $places = $currency['decimals'];
        $fraction = $places === 0 ? '' : '(?:\.\d{1,'.$places.'})?';

        return ['string', 'regex:/^\d{1,14}'.$fraction.'$/D', 'numeric', 'gt:0', function ($attribute, $value, $fail) use ($account, $currency): void {
            if ($account->platform === 'google') {
                $micros = $this->micros($value);
                if (strlen($micros) > 18 || (int) $micros % $currency['increment'] !== 0) {
                    $fail('El importe debe respetar la unidad de '.$currency['code'].' y el límite admitido.');
                }
            }
        }];
    }

    private function moneyField(string $label, ?array $currency, array $when = [], bool $required = false): array
    {
        return $this->field($label.($currency ? ' ('.$currency['code'].')' : ''), 'money', when: $when, required: $required, help: $currency ? $this->currencyHelp($currency) : null);
    }

    private function currencyHelp(array $currency): string
    {
        return $currency['decimals'] === 0
            ? 'Ingresa el valor sin decimales ni separadores de miles.'
            : 'Hasta '.$currency['decimals'].' decimales. Usa coma o punto decimal y omite los separadores de miles.';
    }

    private function currencySignature(AdvertisingAccount $account, array $currency): string
    {
        $identity = [$account->customer->id, $account->platform, $account->id, $currency['code'], $currency['decimals'], $currency['increment']];

        return hash_hmac('sha256', implode(':', $identity), (string) config('app.key'));
    }

    private function normalizePreviouslyQueuedMeta(array $inputs, int $places): array
    {
        if ($places > 0) {
            foreach (['amount', 'spend_cap'] as $field) {
                $amount = $inputs[$field] ?? null;
                if (is_string($amount) && ctype_digit($amount)) {
                    $amount = str_pad($amount, $places + 1, '0', STR_PAD_LEFT);
                    $inputs[$field] = substr($amount, 0, -$places).'.'.substr($amount, -$places);
                }
            }
        }
        if (is_string($inputs['label_ids'] ?? null)) {
            $inputs['label_ids'] = $this->ids($inputs['label_ids']);
        }

        return $inputs;
    }

    private function ids(string $value): array
    {
        return array_values(array_unique(preg_split('/[\s,]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY)));
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages(['campaign.'.$field => $message]);
    }

    private function metaCountries(): array
    {
        $labels = trans('advertising_countries', [], 'es');
        uasort($labels, fn ($left, $right) => strnatcasecmp(Str::ascii($left), Str::ascii($right)));

        return $labels;
    }
}
