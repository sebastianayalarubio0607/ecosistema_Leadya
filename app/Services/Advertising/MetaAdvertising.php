<?php

namespace App\Services\Advertising;

use App\Models\MetaForm;
use Illuminate\Validation\ValidationException;

class MetaAdvertising
{
    private const RESOURCES = [
        'campaign' => ['campaigns', 'id,account_id,name,status,effective_status,objective,buying_type,daily_budget,lifetime_budget,bid_strategy,special_ad_categories,start_time,stop_time'],
        'group' => ['adsets', 'id,account_id,name,campaign_id,status,effective_status,daily_budget,lifetime_budget,bid_amount,bid_strategy,targeting,start_time,end_time,destination_type,optimization_goal,billing_event,promoted_object,attribution_spec'],
        'ad' => ['ads', 'id,account_id,name,adset_id,campaign_id,status,effective_status,creative{id,name,object_story_spec,object_story_id,url_tags},tracking_specs,conversion_domain'],
        'creative' => ['adcreatives', 'id,account_id,name,object_story_spec,object_story_id,asset_feed_spec,url_tags,body,title'],
        'form' => ['leadgen_forms', 'id,name,status,locale,questions'],
        'image' => ['adimages', 'hash,name,status,width,height,url_128'],
        'video' => ['advideos', 'id,title,description'],
    ];

    private const FORM_FIELDS = [
        'campaign' => ',spend_cap,is_adset_budget_sharing_enabled',
        'group' => ',daily_min_spend_target,daily_spend_cap,lifetime_min_spend_target,lifetime_spend_cap,dsa_beneficiary,dsa_payor',
        'ad' => ',ad_schedule_start_time,ad_schedule_end_time',
    ];

    private const WRITABLE = [
        'campaign' => 'name objective buying_type daily_budget lifetime_budget bid_strategy special_ad_categories special_ad_category_country spend_cap start_time stop_time promoted_object adlabels budget_remaining campaign_budget_optimization is_adset_budget_sharing_enabled pacing_type',
        'group' => 'name campaign_id daily_budget lifetime_budget daily_min_spend_target daily_spend_cap lifetime_min_spend_target lifetime_spend_cap bid_amount bid_strategy bid_constraints targeting start_time end_time destination_type optimization_goal billing_event promoted_object attribution_spec adset_schedule pacing_type frequency_control_specs optimization_sub_event dsa_beneficiary dsa_payor is_dynamic_creative adlabels',
        'ad' => 'name adset_id creative tracking_specs conversion_specs conversion_domain adlabels ad_schedule_start_time ad_schedule_end_time',
        'creative' => 'name object_story_spec object_story_id asset_feed_spec url_tags body title image_hash video_id degrees_of_freedom_spec contextual_multi_ads authorization_category product_set_id image_crops branded_content_sponsor_page_id platform_customizations destination_set_id interactive_components_spec creative_sourcing_spec',
        'form' => 'name privacy_policy questions locale context_card custom_disclaimer thank_you_page follow_up_action_url question_page_custom_headline block_display_for_non_targeted_viewer is_optimized_for_quality is_phone_sms_verify_enabled tracking_parameters is_for_canvas is_lead_capture_ai_agent_enabled',
        'image' => 'bytes',
        'video' => 'file_url title description',
    ];

    public function __construct(private AdvertisingTransport $transport) {}

    public function advancedFields(string $resource, bool $creating): array
    {
        $fields = explode(' ', self::WRITABLE[$resource]);

        return $creating ? $fields : array_values(array_diff($fields, ['objective', 'buying_type', 'campaign_id', 'adset_id']));
    }

    public function listing(AdvertisingAccount $account, string $resource, ?string $cursor, ?string $parentId = null): array
    {
        [$edge, $fields] = self::RESOURCES[$resource];
        $owner = $resource === 'form' ? (string) $account->page?->meta_page_id : 'act_'.$account->id;
        if ($owner === '') {
            return ['rows' => [], 'next' => null];
        }
        $params = array_filter(['fields' => $fields, 'limit' => 30, 'after' => $cursor], fn ($value) => $value !== null);
        if ($parentId !== null && in_array($resource, ['ad', 'group'], true)) {
            $this->find($account, $resource === 'group' ? 'campaign' : 'group', $parentId);
            $owner = $parentId;
        }
        $response = $this->transport->meta($account, 'GET', $owner.'/'.$edge, $params, $resource === 'form')['data'];

        return [
            'rows' => array_map(fn (array $row) => $this->row($row), $response['data'] ?? []),
            'next' => data_get($response, 'paging.next') ? data_get($response, 'paging.cursors.after') : null,
        ];
    }

    public function find(AdvertisingAccount $account, string $resource, string $id, bool $formFields = false): array
    {
        if ($resource === 'image') {
            abort_unless(preg_match('/^[a-f0-9]{32}$/iD', $id), 404);
            [$edge, $fields] = self::RESOURCES[$resource];
            $results = $this->transport->meta($account, 'GET', 'act_'.$account->id.'/'.$edge, ['fields' => $fields, 'hashes' => json_encode([$id])])['data']['data'] ?? [];
            $image = collect($results)->first(fn ($item) => ($item['hash'] ?? null) === $id);
            abort_unless($image, 404);

            return $this->row($image);
        }
        if ($resource === 'video') {
            throw new AdvertisingApiException('Consulta la biblioteca de videos de esta cuenta en Meta Ads Manager.', external: true);
        }
        abort_unless(ctype_digit($id), 404);
        $form = $resource === 'form';
        abort_if($form && ! $account->page, 422, 'Selecciona la página titular del formulario.');
        $fields = self::RESOURCES[$resource][1].($form ? ',page_id' : '');
        if ($formFields) {
            $fields .= self::FORM_FIELDS[$resource] ?? '';
        }
        $row = $this->transport->meta($account, 'GET', $id, ['fields' => $fields], $form)['data'];
        $owner = $form ? (string) $account->page->meta_page_id : $account->id;
        $actual = (string) ($row[$form ? 'page_id' : 'account_id'] ?? '');
        abort_unless($owner === $actual && (string) ($row['id'] ?? '') === $id, 404);

        return $this->row($row);
    }

    public function copy(AdvertisingAccount $account, string $resource, string $source, ?string $parent, string $suffix): array
    {
        $payload = ['status_option' => 'PAUSED', 'rename_options' => ['rename_strategy' => 'ONLY_TOP_LEVEL_RENAME', 'rename_suffix' => $suffix]];
        if ($resource !== 'ad') {
            $payload['deep_copy'] = false;
        }
        if ($parent !== null) {
            $payload[$resource === 'group' ? 'campaign_id' : 'adset_id'] = $parent;
        }
        $response = $this->transport->meta($account, 'POST', $source.'/copies', $payload);
        $field = ['campaign' => 'copied_campaign_id', 'group' => 'copied_adset_id', 'ad' => 'copied_ad_id'][$resource];
        $id = (string) ($response['data'][$field] ?? '');
        if (! ctype_digit($id)) {
            throw new AdvertisingApiException('Meta recibió la copia sin devolver el ID. Revisa la cuenta antes de repetirla.', $response['request_id'], unknown: true);
        }

        return ['id' => $id, 'request_id' => $response['request_id']];
    }

    public function instagram(AdvertisingAccount $account, string $page): array
    {
        $data = $this->transport->meta($account, 'GET', $page, [
            'fields' => 'instagram_business_account{id,username},connected_instagram_account{id,username}',
        ])['data'];
        $result = [];
        foreach (['instagram_business_account', 'connected_instagram_account'] as $field) {
            $id = (string) ($data[$field]['id'] ?? '');
            if (ctype_digit($id)) {
                $result[$id] = $data[$field]['username'] ?? $id;
            }
        }

        return $result;
    }

    public function verifyVideo(AdvertisingAccount $account, string $id): void
    {
        $cursor = null;
        $visited = [];
        do {
            $page = $this->listing($account, 'video', $cursor);
            if (in_array($id, array_column($page['rows'], 'id'), true)) {
                return;
            }
            $cursor = $page['next'];
            if ($cursor === null || isset($visited[$cursor])) {
                break;
            }
            $visited[$cursor] = true;
        } while (count($visited) < 10);

        throw ValidationException::withMessages(['video' => 'El video no está disponible en la biblioteca consultada para esta cuenta.']);
    }

    public function customAudiences(AdvertisingAccount $account): array
    {
        $audiences = [];
        $cursor = null;
        $visited = [];
        do {
            $params = array_filter(['fields' => 'id,name', 'limit' => 100, 'after' => $cursor]);
            $data = $this->transport->meta($account, 'GET', 'act_'.$account->id.'/customaudiences', $params)['data'];
            foreach ($data['data'] ?? [] as $item) {
                if (ctype_digit((string) ($item['id'] ?? '')) && filled($item['name'] ?? null)) {
                    $audiences[$item['id']] = (string) $item['name'];
                }
            }
            $cursor = data_get($data, 'paging.next') ? data_get($data, 'paging.cursors.after') : null;
            if ($cursor === null || isset($visited[$cursor])) {
                break;
            }
            $visited[$cursor] = true;
        } while (count($visited) < 5);

        asort($audiences, SORT_NATURAL | SORT_FLAG_CASE);

        return $audiences;
    }

    public function validateCampaign(AdvertisingAccount $account, array $native): void
    {
        $payload = $this->configuration($account, 'campaign', 'create', ['native' => $native, 'values' => []], null);
        $this->validateMutation($account, 'act_'.$account->id.'/campaigns', $payload);
    }

    public function validateAdSet(AdvertisingAccount $account, array $native, ?string $campaignId, ?array $campaign): void
    {
        if ($campaignId !== null) {
            $payload = $native + ['campaign_id' => $campaignId];
        } else {
            abort_unless($campaign, 422, 'Selecciona la campaña que recibirá este conjunto.');
            $payload = $native + ['campaign_spec' => $campaign + ['status' => 'PAUSED']];
        }
        $this->validateReferences($account, $payload);
        $this->validateMutation($account, 'act_'.$account->id.'/adsets', $payload + ['status' => 'PAUSED'], ($native['destination_type'] ?? null) === 'ON_AD');
    }

    public function validateAdSetUpdate(AdvertisingAccount $account, string $id, array $command, array $before): void
    {
        $payload = $this->configuration($account, 'group', 'update', $command, $before);
        $this->validateMutation($account, $id, $payload);
    }

    private function validateMutation(AdvertisingAccount $account, string $path, array $payload, bool $pageToken = false): void
    {
        $reply = $this->transport->meta($account, 'POST', $path, $payload + [
            'execution_options' => ['validate_only'],
        ], pageToken: $pageToken, validateOnly: true);
        if (($reply['data']['success'] ?? null) !== true) {
            throw new AdvertisingApiException('Meta no confirmó la validación. Vuelve a revisar la configuración.', $reply['request_id']);
        }
    }

    public function mutate(AdvertisingAccount $account, string $resource, string $action, ?string $id, array $command, ?array $before): array
    {
        $form = $resource === 'form';
        abort_if($form && ! $account->page, 422, 'Selecciona una página de Meta.');
        $owner = $form ? (string) $account->page->meta_page_id : 'act_'.$account->id;
        $path = $action === 'create' ? $owner.'/'.self::RESOURCES[$resource][0] : $id;
        $method = $action === 'remove' && ! $form ? 'DELETE' : 'POST';
        $payload = match ($action) {
            'activate' => ['status' => 'ACTIVE'],
            'pause' => ['status' => 'PAUSED'],
            'remove' => ['status' => $form ? 'ARCHIVED' : 'DELETED'],
            default => $this->configuration($account, $resource, $action, $command, $before),
        };
        $reply = $this->transport->meta($account, $method, $path, $payload, $form || ($command['use_page_token'] ?? false));
        $image = $resource === 'image' ? collect($reply['data']['images'] ?? [])->first() : null;
        $resultId = (string) ($image['hash'] ?? $reply['data']['id'] ?? $reply['data']['video_id'] ?? $id);
        if ($resource === 'image' ? ! preg_match('/^[a-f0-9]{32}$/iD', $resultId) : ! ctype_digit($resultId)) {
            throw new AdvertisingApiException('Meta recibió la solicitud sin devolver el ID. Verifica el resultado antes de repetirla.', $reply['request_id'], unknown: true);
        }

        $warning = null;
        if ($form && $action === 'create') {
            try {
                $local = MetaForm::withoutEvents(fn () => MetaForm::withoutGlobalScopes()->firstOrCreate(['meta_form_id' => $resultId], [
                    'meta_page_id' => $account->page->id,
                    'customer_id' => $account->customer->id,
                    'name' => (string) ($payload['name'] ?? $resultId),
                    'locale' => $payload['locale'] ?? null,
                    'status' => false,
                    'meta_status' => 'ACTIVE',
                    'raw_payload' => ['id' => $resultId, 'questions' => $payload['questions'] ?? []],
                ]));
                if ((int) $local->meta_page_id === (int) $account->page->id && $local->customer_id === null) {
                    MetaForm::withoutGlobalScopes()->whereKey($local->id)->whereNull('customer_id')->update(['customer_id' => $account->customer->id]);
                } elseif ((int) $local->customer_id !== (int) $account->customer->id || (int) $local->meta_page_id !== (int) $account->page->id) {
                    $warning = 'El formulario se creó en Meta. Verifica el cliente asignado y el mapeo antes de captar leads.';
                }
            } catch (\Throwable $exception) {
                $warning = 'El formulario se creó en Meta. Sincronízalo y revisa su cliente y mapeo para recibir leads.';
            }
        }

        return ['id' => $resultId, 'after' => $payload, 'request_id' => $reply['request_id'], 'warning' => $warning];
    }

    private function configuration(AdvertisingAccount $account, string $resource, string $action, array $command, ?array $before): array
    {
        $native = $command['native'];
        $values = $command['values'];
        $allowed = $this->advancedFields($resource, $action === 'create');
        $unknown = array_diff(array_keys($native), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['advanced' => 'Campos no admitidos en esta operación: '.implode(', ', $unknown).'.']);
        }

        $converted = array_intersect_key($values, array_flip($allowed));
        foreach (['daily_budget', 'lifetime_budget'] as $field) {
            if (isset($converted[$field]) && ! preg_match('/^\d{1,14}$/D', $converted[$field])) {
                throw ValidationException::withMessages(['values.'.$field => 'Ingresa un importe entero en la unidad mínima de la cuenta.']);
            }
        }
        $payload = array_replace($native, $converted);
        if ($resource === 'image' && isset($command['media'])) {
            $payload['bytes'] = $command['media'];
        }

        if ($resource === 'group' && (isset($values['pixel_id']) || isset($values['conversion_event']))) {
            $payload['promoted_object'] = array_replace((array) ($before['promoted_object'] ?? []), (array) ($native['promoted_object'] ?? []), array_filter([
                'pixel_id' => $values['pixel_id'] ?? null, 'custom_event_type' => $values['conversion_event'] ?? null,
            ]));
        }
        if ($resource === 'ad' && isset($values['creative_id'])) {
            $this->find($account, 'creative', $values['creative_id']);
            $payload['creative'] = ['creative_id' => $values['creative_id']];
        }
        if ($resource === 'creative' && (isset($values['landing_url']) || isset($values['lead_form_id']))) {
            $payload['object_story_spec'] = $this->linkStory($account, $values);
            unset($payload['image_hash']);
        }
        if ($resource === 'form' && isset($values['privacy_url'])) {
            $payload['privacy_policy'] = array_replace((array) ($payload['privacy_policy'] ?? []), ['url' => $values['privacy_url']]);
        }
        if ($resource === 'form' && isset($values['question_types'])) {
            $types = preg_split('/[\r\n,]+/', trim($values['question_types']), -1, PREG_SPLIT_NO_EMPTY);
            $payload['questions'] = array_map(fn ($type) => ['type' => strtoupper(trim($type))], $types);
        }
        if ($action === 'create') {
            $payload = $this->createDefaults($account, $resource, $payload);
        }
        $this->validateReferences($account, $payload);
        if ($payload === []) {
            throw ValidationException::withMessages(['advanced' => 'Indica al menos un cambio.']);
        }

        return $payload;
    }

    private function createDefaults(AdvertisingAccount $account, string $resource, array $payload): array
    {
        $required = match ($resource) {
            'campaign' => ['name', 'objective'],
            'group' => ['name', 'campaign_id'],
            'ad' => ['name', 'adset_id', 'creative'],
            'form' => ['name', 'questions', 'privacy_policy'],
            'image' => ['bytes'],
            'video' => ['file_url'],
            default => ['name'],
        };
        foreach ($required as $field) {
            if (blank($payload[$field] ?? null)) {
                throw ValidationException::withMessages(['advanced' => 'Falta configurar '.$field.'.']);
            }
        }
        if ($resource === 'campaign') {
            $payload += ['special_ad_categories' => []];
        }
        if ($resource === 'group') {
            $this->find($account, 'campaign', (string) $payload['campaign_id']);
        }
        if ($resource === 'ad') {
            $this->find($account, 'group', (string) $payload['adset_id']);
        }
        if (in_array($resource, ['campaign', 'group', 'ad'], true)) {
            $payload['status'] = 'PAUSED';
        }

        return $payload;
    }

    private function linkStory(AdvertisingAccount $account, array $values): array
    {
        abort_unless($account->page, 422, 'Selecciona una página de Meta para crear la creatividad.');
        $url = $values['landing_url'] ?? null;
        $formId = $values['lead_form_id'] ?? null;
        if ($url && $formId) {
            throw ValidationException::withMessages(['values.landing_url' => 'Selecciona una URL de destino o un formulario para esta creatividad.']);
        }
        $destination = $url ?? 'https://fb.me/';

        return ['page_id' => (string) $account->page->meta_page_id, 'link_data' => array_filter([
            'link' => $destination,
            'message' => $values['message'] ?? null,
            'name' => $values['headline'] ?? null,
            'description' => $values['description'] ?? null,
            'image_hash' => $values['image_hash'] ?? null,
            'call_to_action' => ['type' => $values['cta'] ?? ($formId ? 'SIGN_UP' : 'LEARN_MORE'), 'value' => $formId ? ['lead_gen_form_id' => $formId] : ['link' => $destination]],
        ], fn ($value) => $value !== null)];
    }

    private function validateReferences(AdvertisingAccount $account, array|object $data): void
    {
        foreach ($data as $key => $value) {
            if (in_array($key, ['message', 'body'], true) && is_string($value) && preg_match('/@\[\d+\]/', $value)) {
                throw new AdvertisingApiException('Configura la mención de página en Meta Ads Manager. La API de Meta omite esa mención al publicar.', external: true);
            }
            if (in_array($key, ['page_id', 'lead_gen_form_id', 'creative_id'], true)) {
                abort_unless(is_scalar($value) && ctype_digit((string) $value), 422);
                match ($key) {
                    'page_id' => abort_unless((string) $account->page?->meta_page_id === (string) $value, 403, 'La creatividad o el conjunto debe usar la página seleccionada.'),
                    'lead_gen_form_id' => $this->find($account, 'form', (string) $value),
                    'creative_id' => $this->find($account, 'creative', (string) $value),
                };
            } elseif (is_array($value) || is_object($value)) {
                $this->validateReferences($account, $value);
            }
        }
    }

    private function row(array $row): array
    {
        return [
            'id' => (string) ($row['hash'] ?? $row['id'] ?? ''),
            'name' => $row['name'] ?? $row['title'] ?? '(Sin nombre)',
            'status' => $row['status'] ?? null,
            'delivery' => $row['effective_status'] ?? null,
            'parent' => $row['adset_id'] ?? $row['campaign_id'] ?? null,
            'type' => $row['objective'] ?? $row['destination_type'] ?? null,
            'data' => $row,
        ];
    }
}
