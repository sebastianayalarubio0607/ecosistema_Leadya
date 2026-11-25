<?php

namespace App\Services\Advertising;

use Illuminate\Support\Facades\Validator;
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
                    + ['daily_budget' => ['Presupuesto diario (unidad mínima de la cuenta)', 'text'], 'lifetime_budget' => ['Presupuesto total (unidad mínima de la cuenta)', 'text']],
                'group' => $name + ($creating ? ['campaign_id' => ['ID de campaña', 'text']] : []) + [
                    'destination_type' => ['Destino', ['WEBSITE', 'ON_AD', 'WHATSAPP', 'MESSENGER', 'INSTAGRAM_DIRECT', 'APP', 'PHONE_CALL', 'LEAD_FORM_MESSENGER']], 'optimization_goal' => ['Objetivo de optimización', 'text'], 'billing_event' => ['Evento de facturación', 'text'],
                    'daily_budget' => ['Presupuesto diario (unidad mínima de la cuenta)', 'text'], 'lifetime_budget' => ['Presupuesto total (unidad mínima de la cuenta)', 'text'],
                    'start_time' => ['Inicio (ISO 8601)', 'text'], 'end_time' => ['Fin (ISO 8601)', 'text'],
                    'pixel_id' => ['ID del píxel o dataset', 'text'], 'conversion_event' => ['Evento de conversión web (por ejemplo LEAD)', 'text'],
                ],
                'ad' => $name + ($creating ? ['adset_id' => ['ID del conjunto de anuncios', 'text']] : []) + ['creative_id' => ['ID de la creatividad', 'text']],
                'creative' => $name + $url + [
                    'url_tags' => ['Parámetros de URL / UTM', 'text'], 'lead_form_id' => ['ID del formulario instantáneo', 'text'],
                    'message' => ['Texto principal', 'text'], 'headline' => ['Título', 'text'], 'description' => ['Descripción', 'text'],
                    'image_hash' => ['Hash de la imagen en Meta', 'text'], 'cta' => ['Botón de llamada a la acción', 'text'],
                ],
                'form' => $name + ['privacy_url' => ['URL de la política de privacidad', 'url'], 'locale' => ['Idioma y región (por ejemplo ES_LA)', 'text'], 'question_types' => ['Tipos de preguntas (uno por línea, por ejemplo FULL_NAME, EMAIL, PHONE)', 'textarea'], 'follow_up_action_url' => ['URL después del formulario', 'url']],
                'video' => ['file_url' => ['URL pública del archivo de video', 'url'], 'title' => ['Título', 'text'], 'description' => ['Descripción', 'text']],
                default => [],
            };
        }

        $tracking = ['trackingUrlTemplate' => ['Plantilla de seguimiento', 'text'], 'finalUrlSuffix' => ['Sufijo de URL final', 'text']];

        return match ($resource) {
            'campaign' => $name + ($creating ? ['advertisingChannelType' => ['Tipo', ['SEARCH', 'DISPLAY', 'SHOPPING', 'MULTI_CHANNEL', 'DEMAND_GEN', 'PERFORMANCE_MAX', 'HOTEL', 'LOCAL_SERVICES', 'VIDEO']]] : [])
                + [
                    'budget' => ['Importe del presupuesto (moneda de la cuenta)', 'decimal'],
                    'bidding_mode' => ['Estrategia de puja', ['targetSpend', 'maximizeConversions', 'maximizeConversionValue', 'manualCpc', 'targetCpa', 'targetRoas', 'targetImpressionShare', 'targetCpm']],
                    'containsEuPoliticalAdvertising' => ['Publicidad política en la Unión Europea', ['DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING', 'CONTAINS_EU_POLITICAL_ADVERTISING']],
                    'startDateTime' => ['Inicio (AAAA-MM-DD hh:mm:ss)', 'text'], 'endDateTime' => ['Fin (AAAA-MM-DD hh:mm:ss)', 'text'],
                ] + $tracking,
            'group' => $name + ($creating ? ['campaign' => ['ID de campaña', 'text'], 'type' => ['Tipo de grupo', 'text']] : []) + $tracking,
            'ad' => ($creating ? ['adGroup' => ['ID del grupo', 'text']] : []) + $url + $tracking + [
                'headlines' => ['Títulos (uno por línea, anuncios adaptables de búsqueda)', 'textarea'],
                'descriptions' => ['Descripciones (una por línea, anuncios adaptables de búsqueda)', 'textarea'],
            ],
            'asset-group' => $name + ($creating ? ['campaign' => ['ID de campaña', 'text']] : []) + $url,
            'asset' => $name,
            'campaign-criterion', 'campaign-asset' => $creating ? ['campaign' => ['ID de campaña', 'text']] : [],
            'group-criterion', 'group-asset' => $creating ? ['adGroup' => ['ID del grupo', 'text']] : [],
            'asset-group-asset', 'asset-group-signal' => $creating ? ['assetGroup' => ['ID del grupo de recursos', 'text']] : [],
            'conversion' => $name + ($creating ? ['type' => ['Tipo de conversión (por ejemplo WEBPAGE)', 'text'], 'category' => ['Categoría (por ejemplo SUBMIT_LEAD_FORM)', 'text']] : []),
            'conversion-config' => ['goalConfigLevel' => ['Origen de objetivos de conversión', ['CUSTOMER', 'CAMPAIGN']]],
            default => [],
        };
    }

    public function payload(string $platform, string $resource, bool $creating, ?string $advanced, array $inputs): array
    {
        $data = $this->decode($advanced);
        $rules = [];
        foreach ($this->fields($platform, $resource, $creating) as $field => [, $type]) {
            $rules['values.'.$field] = match (true) {
                $type === 'url' => 'nullable|string|max:2048|url:http,https',
                $type === 'decimal' => ['nullable', 'regex:/^\d{1,10}(?:\.\d{1,6})?$/D'],
                default => 'nullable|string|max:8000',
            };
        }
        Validator::make(['values' => $inputs], $rules)->validate();

        $values = array_filter(array_intersect_key($inputs, $this->fields($platform, $resource, $creating)), fn ($value) => $value !== null && $value !== '');
        foreach (['campaign_id', 'adset_id', 'creative_id', 'lead_form_id', 'pixel_id', 'campaign', 'adGroup', 'assetGroup'] as $id) {
            if (isset($values[$id]) && ! ctype_digit($values[$id])) {
                throw ValidationException::withMessages(['values.'.$id => 'Ingresa un ID numérico.']);
            }
        }

        return ['native' => $data, 'values' => $values];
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
