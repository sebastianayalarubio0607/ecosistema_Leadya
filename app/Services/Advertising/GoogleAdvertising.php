<?php

namespace App\Services\Advertising;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GoogleAdvertising
{
    private const RESOURCES = [
        'campaign' => ['campaign', 'campaigns', 'name,status,advertising_channel_type,advertising_channel_sub_type,campaign_budget,bidding_strategy_type,start_date_time,end_date_time,tracking_url_template,final_url_suffix,contains_eu_political_advertising,primary_status'],
        'group' => ['ad_group', 'adGroups', 'name,status,type,campaign,cpc_bid_micros,cpm_bid_micros,target_cpa_micros,tracking_url_template,final_url_suffix,primary_status'],
        'ad' => ['ad_group_ad', 'adGroupAds', 'status,ad_group,ad.id,ad.name,ad.type,ad.final_urls,ad.tracking_url_template,ad.final_url_suffix,ad.responsive_search_ad.headlines,ad.responsive_search_ad.descriptions,primary_status'],
        'asset-group' => ['asset_group', 'assetGroups', 'name,status,campaign,final_urls,final_mobile_urls,path1,path2,primary_status'],
        'asset' => ['asset', 'assets', 'name,type,text_asset.text'],
        'campaign-asset' => ['campaign_asset', 'campaignAssets', 'campaign,asset,field_type,status'],
        'group-asset' => ['ad_group_asset', 'adGroupAssets', 'ad_group,asset,field_type,status'],
        'asset-group-asset' => ['asset_group_asset', 'assetGroupAssets', 'asset_group,asset,field_type,status'],
        'asset-group-signal' => ['asset_group_signal', 'assetGroupSignals', 'asset_group,audience.audience,search_theme.text'],
        'campaign-criterion' => ['campaign_criterion', 'campaignCriteria', 'campaign,type,negative,bid_modifier,status,keyword.text,keyword.match_type,location.geo_target_constant,language.language_constant'],
        'group-criterion' => ['ad_group_criterion', 'adGroupCriteria', 'ad_group,type,negative,status,keyword.text,keyword.match_type,cpc_bid_micros'],
        'conversion-goal' => ['campaign_conversion_goal', 'campaignConversionGoals', 'campaign,category,origin,biddable'],
        'conversion-config' => ['conversion_goal_campaign_config', 'conversionGoalCampaignConfigs', 'campaign,goal_config_level,custom_conversion_goal'],
        'conversion' => ['conversion_action', 'conversionActions', 'name,type,category,status,primary_for_goal,counting_type,click_through_lookback_window_days'],
    ];

    private const FORM_FIELDS = [
        'group' => ',cpv_bid_micros,target_cpm_micros,optimized_targeting_enabled',
        'conversion' => ',view_through_lookback_window_days,value_settings.default_value,value_settings.always_use_default_value',
    ];

    private const FIELDS = [
        'campaign' => 'name advertisingChannelType advertisingChannelSubType campaignBudget budgetSettings containsEuPoliticalAdvertising networkSettings startDateTime endDateTime trackingUrlTemplate finalUrlSuffix urlCustomParameters biddingStrategy manualCpc manualCpm manualCpv maximizeConversions maximizeConversionValue targetSpend targetCpa targetRoas targetImpressionShare targetCpm commission percentCpc fixedCpm dynamicSearchAdsSetting shoppingSetting appCampaignSetting hotelSetting geoTargetTypeSetting frequencyCaps optimizationGoalSetting selectiveOptimization paymentMode vanityPharma videoBrandSafetySuitability urlExpansionOptOut assetAutomationSettings brandGuidelinesEnabled demandGenCampaignSettings localServicesCampaignSettings',
        'group' => 'name campaign type cpcBidMicros cpmBidMicros cpvBidMicros targetCpaMicros targetCpmMicros targetRoas percentCpcBidMicros trackingUrlTemplate finalUrlSuffix urlCustomParameters optimizedTargetingEnabled targetingSetting adRotationMode displayCustomBidDimension demandGenAdGroupSettings effectiveTargetCpaMicros',
        'ad' => 'name finalUrls finalMobileUrls trackingUrlTemplate finalUrlSuffix urlCustomParameters devicePreference displayUrl responsiveSearchAd responsiveDisplayAd demandGenMultiAssetAd demandGenCarouselAd demandGenVideoResponsiveAd demandGenProductAd appAd appEngagementAd appPreRegistrationAd shoppingProductAd shoppingComparisonListingAd hotelAd dynamicSearchAd expandedDynamicSearchAd imageAd displayUploadAd localAd callAd videoResponsiveAd videoAd',
        'asset-group' => 'name campaign finalUrls finalMobileUrls path1 path2 links signals',
        'asset' => 'name textAsset imageAsset youtubeVideoAsset mediaBundleAsset leadFormAsset sitelinkAsset calloutAsset structuredSnippetAsset callAsset priceAsset promotionAsset mobileAppAsset businessMessageAsset hotelCalloutAsset pageFeedAsset dynamicEducationAsset dynamicFlightsAsset dynamicHotelsAndRentalsAsset dynamicJobsAsset dynamicLocalAsset dynamicRealEstateAsset dynamicTravelAsset dynamicCustomAsset',
        'campaign-asset' => 'campaign asset fieldType',
        'group-asset' => 'adGroup asset fieldType',
        'asset-group-asset' => 'assetGroup asset fieldType',
        'asset-group-signal' => 'assetGroup audience searchTheme',
        'campaign-criterion' => 'campaign bidModifier negative keyword placement mobileAppCategory mobileApplication location locationGroup language device adSchedule ageRange gender incomeRange parentalStatus userList contentLabel carrier operatingSystemVersion ipBlock proximity topic webPage youtubeVideo youtubeChannel combinedAudience customAudience keywordTheme localServiceId serviceRadius brandList',
        'group-criterion' => 'adGroup cpcBidMicros cpmBidMicros cpvBidMicros percentCpcBidMicros bidModifier finalUrls finalMobileUrls trackingUrlTemplate finalUrlSuffix urlCustomParameters negative keyword placement mobileAppCategory mobileApplication ageRange gender incomeRange parentalStatus topic userList userInterest youtubeVideo youtubeChannel customAudience combinedAudience audience webPage listingGroup location language',
        'conversion-goal' => 'biddable',
        'conversion-config' => 'goalConfigLevel customConversionGoal',
        'conversion' => 'name type category primaryForGoal countingType clickThroughLookbackWindowDays viewThroughLookbackWindowDays valueSettings attributionModelSettings phoneCallDurationSeconds appId firebaseSettings thirdPartyAppAnalyticsSettings',
    ];

    public function __construct(private AdvertisingTransport $transport, private AdvertisingEditor $editor) {}

    public function advancedFields(string $resource, bool $creating): array
    {
        $fields = explode(' ', self::FIELDS[$resource]);

        return $creating ? $fields : array_values(array_diff($fields, ['advertisingChannelType', 'advertisingChannelSubType', 'campaign', 'adGroup', 'assetGroup', 'asset', 'fieldType', 'type', 'negative']));
    }

    public function listing(AdvertisingAccount $account, string $resource, ?string $cursor, ?string $parentId = null): array
    {
        $scope = implode(':', [$account->customer->id, $account->id, $resource, $parentId]);
        $state = ['scope' => $scope, 'batch' => (string) Str::uuid(), 'offset' => 0, 'provider' => null];
        if ($cursor !== null) {
            try {
                $state = json_decode(Crypt::decryptString($cursor), true, 8, JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                abort(422, 'La página solicitada no es válida.');
            }
            abort_unless($state['scope'] === $scope, 422, 'La página solicitada pertenece a otra consulta.');
        }
        $cacheKey = 'advertising:google:page:'.$state['batch'];
        $result = Cache::get($cacheKey) ?? $this->search($account, $resource, null, $state['provider'], $parentId);
        $offset = $state['offset'];
        $raw = $result['results'] ?? [];
        $rows = array_map(fn ($item) => $this->row($resource, $item), array_slice($raw, $offset, 30));
        $next = null;
        if ($offset + 30 < count($raw)) {
            if ($offset === 0) {
                Cache::put($cacheKey, $result, now()->addMinutes(3));
            }
            $next = $state;
            $next['offset'] += 30;
        } elseif (! empty($result['nextPageToken'])) {
            $next = ['scope' => $scope, 'batch' => (string) Str::uuid(), 'offset' => 0, 'provider' => $result['nextPageToken']];
        }

        return ['rows' => $rows, 'next' => $next ? Crypt::encryptString(json_encode($next, JSON_THROW_ON_ERROR)) : null];
    }

    public function find(AdvertisingAccount $account, string $resource, string $id, bool $formFields = false): array
    {
        abort_unless(preg_match('/^[0-9A-Z_~]+$/D', $id), 404);
        [, $collection] = self::RESOURCES[$resource];
        $result = $this->search($account, $resource, "customers/{$account->id}/{$collection}/{$id}", formFields: $formFields);
        abort_unless(isset($result['results'][0]), 404, 'El recurso no pertenece a la cuenta o ya fue retirado.');

        return $this->row($resource, $result['results'][0]);
    }

    public function mutate(AdvertisingAccount $account, string $resource, string $action, ?string $id, array $command, ?array $before): array
    {
        [$entity, $collection] = self::RESOURCES[$resource];
        $operation = Str::camel($entity).'Operation';
        $name = $id !== null ? "customers/{$account->id}/{$collection}/{$id}" : null;
        $operations = [];
        $payload = [];

        if ($action === 'remove') {
            $operations[] = [$operation => ['remove' => $name]];
            $payload = ['status' => 'REMOVED'];
        } elseif (in_array($action, ['activate', 'pause'], true)) {
            $payload = ['status' => $action === 'activate' ? 'ENABLED' : ($resource === 'conversion' ? 'HIDDEN' : 'PAUSED')];
            $operations[] = [$operation => $this->update($name, $payload)];
        } else {
            [$operations, $payload] = $this->configuration($account, $resource, $action, $name, $command, $before);
        }

        $request = ['mutateOperations' => $operations];
        $this->transport->google($account, 'googleAds:mutate', $request + ['validateOnly' => true]);
        $reply = $this->transport->google($account, 'googleAds:mutate', $request, writes: true);
        $resultId = $id;
        if ($action === 'create') {
            $resultKey = Str::camel($entity).'Result.resourceName';
            foreach ($reply['data']['mutateOperationResponses'] ?? [] as $result) {
                if ($returned = data_get($result, $resultKey)) {
                    $resultId = Str::afterLast($returned, '/');
                    break;
                }
            }
            if ($resultId === null) {
                throw new AdvertisingApiException('Google no devolvió el identificador del recurso. Verifica el resultado antes de repetir.', $reply['request_id'], unknown: true);
            }
        }

        return ['id' => $resultId, 'after' => $payload, 'request_id' => $reply['request_id']];
    }

    private function search(AdvertisingAccount $account, string $resource, ?string $name, ?string $cursor = null, ?string $parentId = null, bool $formFields = false): array
    {
        [$entity, , $fields] = self::RESOURCES[$resource];
        if ($formFields) {
            $fields .= self::FORM_FIELDS[$resource] ?? '';
        }
        $select = array_map(fn ($field) => $entity.'.'.$field, explode(',', $fields));
        $select[] = $entity.'.resource_name';
        if (in_array($resource, ['group', 'ad', 'asset-group'], true)) {
            $select[] = 'campaign.advertising_channel_type';
        }
        if ($resource === 'campaign') {
            array_push($select, 'campaign_budget.amount_micros', 'campaign_budget.total_amount_micros', 'campaign_budget.explicitly_shared', 'campaign_budget.reference_count', 'customer.currency_code');
        }
        $query = 'SELECT '.implode(', ', $select).' FROM '.$entity;
        $filters = [];
        if ($name !== null) {
            $filters[] = "{$entity}.resource_name = '{$name}'";
        } elseif (in_array($resource, ['campaign', 'group', 'ad', 'asset-group', 'campaign-asset', 'group-asset', 'asset-group-asset', 'campaign-criterion', 'group-criterion', 'conversion'], true)) {
            $filters[] = "{$entity}.status != 'REMOVED'";
        }
        $parent = $this->editor->parentKind($resource);
        if ($parentId !== null && $parent !== null) {
            abort_unless(ctype_digit($parentId), 422);
            [, $collection] = self::RESOURCES[$parent];
            $field = ['campaign' => 'campaign', 'group' => 'ad_group', 'asset-group' => 'asset_group'][$parent];
            $filters[] = "{$entity}.{$field} = 'customers/{$account->id}/{$collection}/{$parentId}'";
        }
        if ($filters !== []) {
            $query .= ' WHERE '.implode(' AND ', $filters);
        }
        $request = ['query' => $query];
        if ($cursor !== null) {
            $request['pageToken'] = $cursor;
        }

        return $this->transport->google($account, 'googleAds:search', $request)['data'];
    }

    private function row(string $resource, array $item): array
    {
        [$entity] = self::RESOURCES[$resource];
        $data = $item[Str::camel($entity)] ?? [];
        $id = Str::afterLast((string) ($data['resourceName'] ?? ''), '/');
        $parent = $data['adGroup'] ?? $data['campaign'] ?? $data['assetGroup'] ?? null;
        $name = $data['name'] ?? data_get($data, 'ad.name') ?? data_get($data, 'keyword.text') ?? $data['category'] ?? $data['fieldType'] ?? data_get($data, 'textAsset.text') ?? data_get($data, 'searchTheme.text') ?? $id;
        $data['budget_details'] = $item['campaignBudget'] ?? null;
        $data['currency'] = data_get($item, 'customer.currencyCode');
        $type = $data['advertisingChannelType'] ?? $data['type'] ?? data_get($data, 'ad.type');
        $data['context_type'] = $resource === 'campaign' ? $type : data_get($item, 'campaign.advertisingChannelType');

        return ['id' => $id, 'name' => $name, 'status' => $data['status'] ?? null, 'delivery' => $data['primaryStatus'] ?? null, 'parent' => $parent ? Str::afterLast($parent, '/') : null, 'type' => $type, 'data' => $data];
    }

    private function configuration(AdvertisingAccount $account, string $resource, string $action, ?string $name, array $command, ?array $before): array
    {
        $creating = $action === 'create';
        $native = $command['native'];
        $values = $command['values'];
        $allowed = $this->advancedFields($resource, $creating);
        $unknown = array_diff(array_keys($native), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['advanced' => 'Campos no admitidos en esta operación: '.implode(', ', $unknown).'.']);
        }

        $this->validateReferences($account, $native);
        $data = array_replace($native, array_intersect_key($values, array_flip($allowed)));
        foreach (['campaign' => 'campaigns', 'adGroup' => 'adGroups', 'assetGroup' => 'assetGroups'] as $key => $collection) {
            if (isset($values[$key])) {
                $data[$key] = "customers/{$account->id}/{$collection}/".$values[$key];
            }
        }
        if (isset($values['landing_url'])) {
            $data['finalUrls'] = [$values['landing_url']];
        }
        if ($resource === 'asset' && isset($command['media'])) {
            $data['imageAsset'] = (object) ['data' => $command['media']];
        }
        if (($data['advertisingChannelType'] ?? null) === 'VIDEO') {
            throw new AdvertisingApiException('Crea campañas del tipo Video en Google Ads. Para gestionar video por API, usa un tipo compatible como Demand Gen.', external: true);
        }
        if ($resource === 'ad') {
            $data = $this->adPayload($account, $data, $values, $creating, $before);
        }

        $operations = [];
        if ($resource === 'campaign') {
            if (isset($values['bidding_mode'])) {
                $modes = $this->biddingModes();
                if (! in_array($values['bidding_mode'], $modes, true)) {
                    throw ValidationException::withMessages(['values.bidding_mode' => 'Selecciona una estrategia de puja válida.']);
                }
                $mode = $values['bidding_mode'];
                $strategy = $data[$mode] ?? (object) [];
                $data = array_diff_key($data, array_flip([...$modes, 'biddingStrategy']));
                $data[$mode] = $strategy;
            }
            [$operations, $data] = $this->campaignBudget($account, $creating, $data, $values, $before);
        }
        $links = $data['links'] ?? [];
        $signals = $data['signals'] ?? [];
        $brandAssets = $creating && $resource === 'campaign' ? ($command['brand_assets'] ?? []) : [];
        unset($data['links'], $data['signals']);
        if ($creating && in_array($resource, ['campaign', 'group', 'asset-group'], true)) {
            $data['status'] = 'PAUSED';
        }
        if ($creating && $resource === 'conversion') {
            $data += ['status' => 'HIDDEN'];
        }
        if ($creating && $resource === 'asset-group' && ($links !== [] || $signals !== [])) {
            $name = "customers/{$account->id}/assetGroups/-2";
            $data['resourceName'] = $name;
        }
        if ($brandAssets !== []) {
            $data['resourceName'] = "customers/{$account->id}/campaigns/-3";
        }

        if ($data !== []) {
            [$entity] = self::RESOURCES[$resource];
            if ($resource === 'ad' && ! $creating) {
                $name = "customers/{$account->id}/ads/".($before['ad']['id'] ?? Str::afterLast($name, '~'));
                $entity = 'ad';
            }
            $operations[] = [Str::camel($entity).'Operation' => $creating ? ['create' => $data] : $this->update($name, $data)];
        }
        foreach ($brandAssets as $fieldType => $assetId) {
            $operations[] = ['campaignAssetOperation' => ['create' => [
                'campaign' => $data['resourceName'], 'asset' => "customers/{$account->id}/assets/{$assetId}", 'fieldType' => $fieldType,
            ]]];
        }
        if ($resource === 'asset-group') {
            $operations = array_merge($operations, $this->assetGroupChildren($account, $name, $links, $signals));
        }
        if ($operations === []) {
            throw ValidationException::withMessages(['advanced' => 'Indica al menos un cambio.']);
        }

        return [$operations, $data + array_filter(['links' => $links, 'signals' => $signals, 'budget' => $values['budget'] ?? null, 'budgetSettings' => $native['budgetSettings'] ?? null, 'brandAssets' => $brandAssets])];
    }

    private function adPayload(AdvertisingAccount $account, array $data, array $values, bool $creating, ?array $before): array
    {
        foreach (['headlines', 'descriptions'] as $field) {
            if (isset($values[$field])) {
                if (! $creating && data_get($before, 'ad.type') !== 'RESPONSIVE_SEARCH_AD') {
                    throw ValidationException::withMessages(['values.'.$field => 'Este campo corresponde a un anuncio adaptable de búsqueda.']);
                }
                $rsa = (array) ($data['responsiveSearchAd'] ?? []);
                $rsa[$field] = array_map(fn ($line) => ['text' => $line], preg_split('/\s*\R\s*/u', trim($values[$field]), -1, PREG_SPLIT_NO_EMPTY));
                $data['responsiveSearchAd'] = (object) $rsa;
            }
        }
        if (! $creating) {
            return $data;
        }
        if (! isset($values['adGroup'])) {
            throw ValidationException::withMessages(['values.adGroup' => 'Indica el grupo de anuncios.']);
        }
        return ['adGroup' => "customers/{$account->id}/adGroups/".$values['adGroup'], 'ad' => $data, 'status' => 'PAUSED'];
    }

    private function campaignBudget(AdvertisingAccount $account, bool $creating, array $data, array $values, ?array $before): array
    {
        $settings = (array) ($data['budgetSettings'] ?? []);
        unset($data['budgetSettings']);
        if (! isset($values['budget']) && $settings === []) {
            return [[], $data];
        }
        if (isset($values['budget'])) {
            $parts = explode('.', $values['budget'], 2);
            $settings['amountMicros'] = (string) ((int) $parts[0] * 1000000 + (int) str_pad($parts[1] ?? '', 6, '0'));
        }
        $allowed = ['name', 'amountMicros', 'totalAmountMicros', 'period', 'deliveryMethod'];
        if (array_diff(array_keys($settings), $allowed) !== [] || isset($data['campaignBudget']) || isset($settings['amountMicros'], $settings['totalAmountMicros'])) {
            throw ValidationException::withMessages(['values.budget' => 'Define un presupuesto nuevo o vincula uno existente, usando parámetros válidos.']);
        }

        $existing = $before['campaignBudget'] ?? null;
        $budgetDetails = $before['budget_details'] ?? [];
        if (! $creating && $existing && isset($budgetDetails['referenceCount']) && ! ($budgetDetails['explicitlyShared'] ?? false) && (int) $budgetDetails['referenceCount'] <= 1) {
            return [[['campaignBudgetOperation' => $this->update($existing, $settings)]], $data];
        }

        $temporary = "customers/{$account->id}/campaignBudgets/-1";
        $settings += ['name' => mb_substr((string) ($data['name'] ?? $before['name'] ?? 'Campaña'), 0, 180).' · '.Str::random(8), 'deliveryMethod' => 'STANDARD'];
        if (isset($settings['totalAmountMicros'])) {
            $settings += ['period' => 'CUSTOM_PERIOD'];
        }
        $settings['explicitlyShared'] = false;
        $settings['resourceName'] = $temporary;
        $data['campaignBudget'] = $temporary;

        return [[['campaignBudgetOperation' => ['create' => $settings]]], $data];
    }

    private function assetGroupChildren(AdvertisingAccount $account, ?string $name, mixed $links, mixed $signals): array
    {
        if (! is_array($links) || ! is_array($signals) || count($links) + count($signals) > 80) {
            throw ValidationException::withMessages(['advanced' => 'Entrega listas de recursos y señales con hasta 80 elementos en total.']);
        }
        $operations = [];
        foreach ($links as $link) {
            $link = (array) $link;
            if (! preg_match('#^customers/'.$account->id.'/assets/\d+$#D', (string) ($link['asset'] ?? '')) || ! isset($link['fieldType'])) {
                throw ValidationException::withMessages(['advanced' => 'Cada vínculo debe indicar un recurso de esta cuenta y su fieldType.']);
            }
            $operations[] = ['assetGroupAssetOperation' => ['create' => ['assetGroup' => $name, 'asset' => $link['asset'], 'fieldType' => $link['fieldType']]]];
        }
        foreach ($signals as $signal) {
            $signal = array_intersect_key((array) $signal, array_flip(['audience', 'searchTheme']));
            if (count($signal) !== 1) {
                throw ValidationException::withMessages(['advanced' => 'Cada señal debe indicar una audiencia o tema de búsqueda.']);
            }
            $operations[] = ['assetGroupSignalOperation' => ['create' => ['assetGroup' => $name] + $signal]];
        }

        return $operations;
    }

    private function biddingModes(): array
    {
        return ['targetSpend', 'maximizeConversions', 'maximizeConversionValue', 'manualCpc', 'manualCpm', 'manualCpv', 'targetCpa', 'targetRoas', 'targetImpressionShare', 'targetCpm', 'percentCpc', 'commission', 'fixedCpm'];
    }

    private function update(string $name, array $values): array
    {
        return ['update' => ['resourceName' => $name] + $values, 'updateMask' => implode(',', $this->fieldPaths($values))];
    }

    private function fieldPaths(array $fields, string $prefix = ''): array
    {
        $paths = [];
        foreach ($fields as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[a-z][A-Za-z0-9]*$/D', $key)) {
                throw ValidationException::withMessages(['advanced' => 'Los nombres de campo de Google deben usar camelCase.']);
            }
            $path = $prefix.$key;
            $paths = array_merge($paths, is_object($value) && (array) $value !== []
                ? $this->fieldPaths((array) $value, $path.'.') : [$path]);
        }

        return $paths;
    }

    private function validateReferences(AdvertisingAccount $account, array|object $fields): void
    {
        foreach ($fields as $field => $value) {
            if (is_string($value) && preg_match('#^customers/(\d+)/#', $value, $matches) && $matches[1] !== $account->id) {
                throw ValidationException::withMessages(['advanced' => 'El recurso '.$field.' debe pertenecer a esta cuenta.']);
            }
            if (is_string($value) && preg_match('#^customers/\d+/[^/]+/-\d+$#D', $value)) {
                throw ValidationException::withMessages(['advanced' => 'Los identificadores temporales se generan al guardar.']);
            }
            if (is_array($value) || is_object($value)) {
                $this->validateReferences($account, $value);
            }
        }
    }
}
