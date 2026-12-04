<?php

namespace App\Services\Advertising;

use App\Models\MetaForm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MetaComposition
{
    public const MAX_GROUPS = 8;
    public const MAX_ADS = 24;

    public const DESTINATIONS = [
        'WEBSITE' => 'Sitio web', 'ON_AD' => 'Formulario instantáneo', 'WHATSAPP' => 'WhatsApp',
        'MESSENGER' => 'Messenger', 'INSTAGRAM_DIRECT' => 'Instagram Direct', 'APP' => 'App',
    ];

    public const GOALS = [
        'OFFSITE_CONVERSIONS' => 'Maximizar conversiones', 'VALUE' => 'Maximizar el valor de las conversiones',
        'LEAD_GENERATION' => 'Maximizar clientes potenciales', 'QUALITY_LEAD' => 'Maximizar clientes potenciales de conversión',
        'LINK_CLICKS' => 'Maximizar clics en el enlace', 'LANDING_PAGE_VIEWS' => 'Maximizar visitas a la página de destino',
        'CONVERSATIONS' => 'Maximizar conversaciones', 'APP_INSTALLS' => 'Maximizar instalaciones',
        'REACH' => 'Maximizar alcance', 'IMPRESSIONS' => 'Maximizar impresiones',
        'AD_RECALL_LIFT' => 'Maximizar el recuerdo del anuncio',
    ];

    public const EVENTS = ['LEAD' => 'Cliente potencial', 'PURCHASE' => 'Compra', 'CONTACT' => 'Contacto', 'COMPLETE_REGISTRATION' => 'Registro completado', 'SCHEDULE' => 'Cita programada', 'ADD_TO_CART' => 'Añadir al carrito', 'INITIATED_CHECKOUT' => 'Inicio de pago', 'SUBMIT_APPLICATION' => 'Solicitud enviada', 'SUBSCRIBE' => 'Suscripción'];
    public const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'audience_network' => 'Audience Network', 'messenger' => 'Messenger', 'threads' => 'Threads'];
    public const CALLS = ['LEARN_MORE' => 'Más información', 'SHOP_NOW' => 'Comprar', 'SIGN_UP' => 'Registrarte', 'GET_QUOTE' => 'Solicitar cotización', 'APPLY_NOW' => 'Solicitar', 'DOWNLOAD' => 'Descargar', 'CONTACT_US' => 'Contactar', 'SUBSCRIBE' => 'Suscribirte'];
    public const FORM_CALLS = ['LEARN_MORE', 'SIGN_UP', 'GET_QUOTE', 'APPLY_NOW', 'DOWNLOAD', 'SUBSCRIBE'];

    public function __construct(
        private AdvertisingAccounts $accounts,
        private CampaignAccountCatalog $catalog,
        private CampaignCreationForm $campaignForm,
        private MetaAdvertising $meta,
    ) {}

    public function lookups(AdvertisingAccount $account, bool $includeLibraries = true): array
    {
        $lookups = $this->catalog->load($account);
        $lookups['countries'] = MetaLocations::countries();
        $lookups['forms'] = MetaForm::withoutGlobalScopes()->with('page')->where('customer_id', $account->customer->id)
            ->where('meta_status', 'ACTIVE')->orderBy('name')->get()->filter(fn ($form) => isset($lookups['pages'][$form->page?->meta_page_id]))
            ->map(fn ($form) => ['id' => (string) $form->meta_form_id, 'name' => $form->name, 'page' => (string) $form->page->meta_page_id])->values()->all();
        $lookups['phones'] = $account->customer->metaWhatsapps()->withoutGlobalScopes()->where('status', true)->get()
            ->filter(fn ($phone) => ctype_digit((string) $phone->phone_number_id) && ctype_digit(ltrim((string) $phone->wa_id, '+')))
            ->mapWithKeys(fn ($phone) => [(string) $phone->phone_number_id => '+'.ltrim((string) $phone->wa_id, '+')])->all();
        $lookups['instagram'] = [];
        $lookups['audiences'] = $this->audiences($account, $lookups['warnings']);
        if (! $includeLibraries) {
            return $lookups;
        }
        foreach (['image' => 'images', 'creative' => 'creatives', 'video' => 'videos'] as $resource => $key) {
            try {
                $rows = $this->meta->listing($account, $resource, null)['rows'];
                $lookups[$key] = collect($rows)->filter(fn ($row) => $row['id'] !== '' && ! in_array($row['status'], ['DELETED', 'ARCHIVED'], true))
                    ->filter(fn ($row) => $resource !== 'creative' || isset($lookups['pages'][$this->creativePage($row['data'])]))
                    ->map(fn ($row) => ['id' => $row['id'], 'name' => $row['name'], 'url' => $row['data']['url_128'] ?? null])->values()->all();
            } catch (AdvertisingApiException) {
                $lookups[$key] = [];
            }
        }
        foreach (array_keys($lookups['pages']) as $page) {
            try {
                $lookups['instagram'][$page] = $this->meta->instagram($account, (string) $page);
            } catch (AdvertisingApiException) {
                $lookups['instagram'][$page] = [];
            }
        }

        return $lookups;
    }

    public function plan(User $actor, AdvertisingAccount $account, string $resource, array $input, array $media): array
    {
        $data = Validator::make($input, [
            'campaign' => $resource === 'campaign' ? 'required|array|max:40' : 'prohibited',
            'currency_signature' => $resource === 'campaign' ? 'required|string|size:64' : 'prohibited',
            'parent' => $resource === 'campaign' ? 'prohibited' : 'required|string|regex:/^\d{1,25}$/D',
            'groups' => $resource === 'ad' ? 'prohibited' : 'required|array|list|max:8',
            'groups.*' => 'array',
            'groups.*.ads' => ($resource === 'campaign' ? 'required' : 'present').'|array|list|max:24',
            'groups.*.ads.*' => 'array',
            'ads' => $resource === 'ad' ? 'required|array|list|max:24' : 'prohibited',
            'ads.*' => 'array',
        ], [
            'groups.required' => 'Agrega al menos un conjunto de anuncios a la campaña.',
            'groups.*.ads.required' => 'Agrega al menos un anuncio a este conjunto antes de enviar la campaña.',
            'ads.required' => 'Agrega al menos un anuncio al conjunto.',
        ])->validate();
        if (count($input['ads'] ?? []) + array_sum(array_map(fn ($group) => count($group['ads']), $input['groups'] ?? [])) > self::MAX_ADS) {
            $this->invalid('groups', 'Puedes preparar hasta '.self::MAX_ADS.' anuncios por envío.');
        }

        $lookup = $this->lookups($account, includeLibraries: false);
        $currency = $lookup['currency'] ?? $this->invalid('currency', $lookup['warnings']['currency']);
        $steps = [];
        if ($resource === 'campaign') {
            $campaign = $this->campaignForm->payload($account, $data['campaign'], currencySignature: $data['currency_signature'])['native'];
            $steps['campaign'] = $this->step('campaign', $campaign, $campaign['promoted_object']['page_id'] ?? null, summary: $this->campaignSummary($account, $data['campaign'], $lookup));
            $campaignParent = ['step' => 'campaign'];
        } else {
            $parentResource = $resource === 'group' ? 'campaign' : 'group';
            $parent = $this->availableResource($account, $parentResource, $data['parent'], 'parent');
            $campaign = $resource === 'group' ? $parent['data'] : [];
            $campaignParent = ['id' => $parent['id'], 'resource' => $parentResource, 'name' => $parent['name'], 'signature' => $this->parentSignature($parent)];
        }

        foreach ($input['groups'] ?? [] as $index => $group) {
            $path = 'groups.'.$index;
            $steps[$path] = $this->group($group, $path, $campaign, $campaignParent, $lookup);
            foreach ($group['ads'] as $adIndex => $ad) {
                $adPath = $path.'.ads.'.$adIndex;
                $steps[$adPath] = $this->ad($account, $ad, $adPath, ['step' => $path], $steps[$path]['native'], $lookup, data_get($media, $adPath), $steps[$path]['page_id']);
            }
        }
        foreach ($input['ads'] ?? [] as $index => $ad) {
            $path = 'ads.'.$index;
            $steps[$path] = $this->ad($account, $ad, $path, $campaignParent, $parent['data'], $lookup, data_get($media, $path));
        }
        foreach ($steps as $step) {
            $this->stepAccount($actor, $account, $step['page_id']);
        }

        return ['currency' => $currency, 'steps' => $steps];
    }

    public function validateForReview(User $actor, AdvertisingAccount $account, array $plan): void
    {
        foreach ($plan['steps'] as $key => $step) {
            if (! in_array($step['resource'], ['campaign', 'group'], true)) {
                continue;
            }
            $scoped = $this->stepAccount($actor, $account, $step['page_id']);
            try {
                if ($step['resource'] === 'campaign') {
                    $this->meta->validateCampaign($scoped, $step['native']);
                } else {
                    $campaign = $plan['steps'][$step['parent']['step'] ?? '']['native'] ?? null;
                    $this->meta->validateAdSet($scoped, $step['native'], $step['parent']['id'] ?? null, $campaign);
                }
            } catch (AdvertisingApiException $exception) {
                $diagnostic = $exception->diagnostic;
                if ($step['resource'] === 'group' && MetaLocations::isConflict($diagnostic)) {
                    $diagnostic['fields'] = array_values(array_unique([...($diagnostic['fields'] ?? []), 'geo_locations']));
                    $diagnostic['user_message'] = trim(($diagnostic['user_message'] ?? '').' '.MetaLocations::conflictGuidance());
                }
                throw new AdvertisingApiException($exception->getMessage(), $exception->requestId, diagnostic: $diagnostic + [
                    'step' => $key, 'resource' => $step['resource'], 'name' => $step['native']['name'],
                ]);
            }
        }
    }

    public function copyPlan(User $actor, AdvertisingAccount $account, string $resource, string $id, bool $children, string $suffix): array
    {
        abort_if($this->accounts->hasOtherMetaAccountCustomers($account), 422, 'La copia de recursos existentes requiere una cuenta exclusiva del cliente.');
        $source = $this->meta->find($account, $resource, $id);
        $this->available($source, 'copy_id');
        $steps = [];
        $this->copySteps($account, $steps, $resource, $source, 'origin', null, $children, $suffix);
        foreach ($steps as $step) {
            $this->stepAccount($actor, $account, $step['page_id']);
        }

        return ['steps' => $steps];
    }

    private function copySteps(AdvertisingAccount $account, array &$steps, string $resource, array $source, string $key, ?array $parent, bool $children, string $suffix): void
    {
        if (count($steps) >= self::MAX_GROUPS + self::MAX_ADS + 1) {
            $this->invalid('copy_id', 'La estructura supera el límite de una copia. Duplica conjuntos por separado.');
        }
        $this->available($source, 'copy_id');
        $data = $source['data'];
        $page = ($resource === 'ad' ? $this->creativePage($data['creative'] ?? []) : null) ?? data_get($data, 'promoted_object.page_id');
        $summary = array_filter([
            'Origen' => $source['name'].' ('.$source['id'].')',
            'Destino de conversión' => self::DESTINATIONS[$data['destination_type'] ?? ''] ?? null,
            'Rendimiento' => self::GOALS[$data['optimization_goal'] ?? ''] ?? null,
            'Inicio' => $data['start_time'] ?? null, 'Fin' => $data['end_time'] ?? $data['stop_time'] ?? null,
            'Creatividad' => $data['creative']['name'] ?? null,
        ]);
        if ($parent === null && $source['parent']) {
            $parentResource = $resource === 'group' ? 'campaign' : 'group';
            $row = $this->meta->find($account, $parentResource, (string) $source['parent']);
            $this->available($row, 'copy_id');
            $parent = ['id' => $row['id'], 'resource' => $parentResource, 'name' => $row['name'], 'signature' => $this->parentSignature($row)];
        }
        $steps[$key] = $this->step($resource, ['name' => $source['name'].$suffix], $page === null ? null : (string) $page, $parent, $summary, [
            'source' => $source['id'], 'suffix' => $suffix, 'signature' => $this->sourceSignature($source),
        ]);
        if (! $children || $resource === 'ad') {
            return;
        }
        $child = $resource === 'campaign' ? 'group' : 'ad';
        $cursor = null;
        $seen = [];
        do {
            $page = $this->meta->listing($account, $child, $cursor, $source['id']);
            foreach ($page['rows'] as $row) {
                if (! in_array($row['status'], ['DELETED', 'ARCHIVED'], true)) {
                    $this->copySteps($account, $steps, $child, $row, $key.'.'.$row['id'], ['step' => $key], true, $suffix);
                }
            }
            $cursor = $page['next'];
            if ($cursor !== null && isset($seen[$cursor])) {
                throw new AdvertisingApiException('Meta repitió la paginación al consultar los recursos para copiar.');
            }
            if ($cursor !== null) {
                $seen[$cursor] = true;
            }
        } while ($cursor !== null);
    }

    public function publish(User $actor, AdvertisingAccount $account, array $plan, callable $saved, ?\Closure $started = null): int
    {
        $steps = $plan['steps'];
        if (isset($plan['currency'], $steps['campaign'])) {
            $groups = array_filter($steps, fn ($step) => $step['resource'] === 'group' && ($step['parent']['step'] ?? null) === 'campaign');
            if ($groups === []) {
                $this->invalid('groups', 'El envío quedó pendiente porque la campaña necesita al menos un conjunto de anuncios.');
            }
            $adParents = array_column(array_column(array_filter($steps, fn ($step) => $step['resource'] === 'ad'), 'parent'), 'step');
            foreach (array_diff(array_keys($groups), $adParents) as $key) {
                $this->invalid($key.'.ads', 'Agrega un anuncio a este conjunto antes de enviar la campaña.');
            }
        }
        $this->checkPlan($actor, $account, $plan);
        $ids = [];
        foreach ($steps as $key => $step) {
            $stage = ['step' => $key, 'resource' => $step['resource'], 'name' => $step['native']['name']];
            $scoped = $this->stepAccount($actor, $account, $step['page_id']);
            $parent = $step['parent']['id'] ?? ($ids[$step['parent']['step'] ?? ''] ?? null);
            if (isset($step['copy'])) {
                $started?->__invoke($stage);
                $result = $this->meta->copy($scoped, $step['resource'], $step['copy']['source'], isset($step['parent']['step']) ? $parent : null, $step['copy']['suffix']);
            } else {
                $native = $step['native'];
                if (isset($step['creative'])) {
                    $creative = $step['creative'];
                    if (isset($step['media'])) {
                        $started?->__invoke($stage + ['phase' => 'Subida de imagen']);
                        $image = $this->meta->mutate($scoped, 'image', 'create', null, ['native' => [], 'values' => [], 'media' => $step['media']], null);
                        $creative['object_story_spec']['link_data']['image_hash'] = $image['id'];
                        $saved('image', $step['native']['name'], $image, null, $key);
                    }
                    $started?->__invoke($stage + ['phase' => 'Creación de la creatividad']);
                    $result = $this->meta->mutate($scoped, 'creative', 'create', null, ['native' => $creative, 'values' => [], 'use_page_token' => isset($step['form_id'])], null);
                    $saved('creative', $step['native']['name'], $result, null, $key);
                    $native['creative'] = ['creative_id' => $result['id']];
                }
                if ($parent !== null) {
                    $native[$step['resource'] === 'group' ? 'campaign_id' : 'adset_id'] = $parent;
                }
                $usePageToken = isset($step['form_id']) || ($native['destination_type'] ?? null) === 'ON_AD';
                $started?->__invoke($stage);
                $result = $this->meta->mutate($scoped, $step['resource'], 'create', null, ['native' => $native, 'values' => [], 'use_page_token' => $usePageToken], null);
            }
            $ids[$key] = $result['id'];
            $saved($step['resource'], $step['native']['name'], $result, $parent, $key);
        }

        return count($ids);
    }

    private function checkPlan(User $actor, AdvertisingAccount $account, array $plan): void
    {
        if (! isset($plan['currency'])) {
            abort_if($this->accounts->hasOtherMetaAccountCustomers($account), 422, 'La cuenta pasó a estar compartida.');
        }
        $selection = [];
        foreach ($plan['steps'] as $step) {
            $selection['pixel_id'] ??= $step['native']['promoted_object']['pixel_id'] ?? null;
            $selection['label_ids'] ??= $step['native']['adlabels'] ?? null;
            $selection['page_id'] ??= $step['page_id'];
        }
        $catalog = isset($plan['currency']) || isset($selection['page_id']) ? $this->catalog->load($account, $selection, fresh: true) : [];
        if (isset($plan['currency']) && $plan['currency'] !== $catalog['currency']) {
            $this->invalid('currency', 'No se pudo confirmar la moneda revisada. Abre el editor y revisa el presupuesto.');
        }
        $checked = [];
        $audiences = null;
        foreach ($plan['steps'] as $key => $step) {
            $this->stepAccount($actor, $account, $step['page_id']);
            if (isset($step['parent']['id']) && ! isset($checked[$step['parent']['id']])) {
                $anchor = $step['parent'];
                $parent = $this->availableResource($account, $anchor['resource'], $anchor['id'], 'parent');
                if ($this->parentSignature($parent) !== $anchor['signature']) {
                    $this->invalid('parent', 'Cambió la campaña o el conjunto de destino. Vuelve a revisar la configuración.');
                }
                $checked[$anchor['id']] = true;
            }
            if (isset($step['copy'])) {
                $source = $this->meta->find($account, $step['resource'], $step['copy']['source']);
                if ($this->sourceSignature($source) !== $step['copy']['signature']) {
                    $this->invalid('copy_id', 'El recurso original cambió. Vuelve a revisar la copia.');
                }
            }
            if (isset($step['page_id']) && ! isset($catalog['pages'][$step['page_id']])) {
                $this->invalid($key.'.page', 'La página elegida dejó de estar disponible. Selecciona una página asignada al cliente y accesible desde la cuenta.');
            }
            if (isset($step['native']['promoted_object']['pixel_id']) && ! isset($catalog['pixels'][$step['native']['promoted_object']['pixel_id']])) {
                $this->invalid($key.'.pixel', 'El conjunto de datos elegido dejó de estar disponible. Selecciona un dataset asignado al cliente y accesible desde la cuenta.');
            }
            foreach ($step['native']['adlabels'] ?? [] as $label) {
                if (! isset($catalog['labels'][$label['id']])) {
                    $this->invalid($key.'.label_ids', 'Elige etiquetas que sigan disponibles en esta cuenta.');
                }
            }
            $targeting = $step['native']['targeting'] ?? [];
            $chosenAudiences = array_merge($targeting['custom_audiences'] ?? [], $targeting['excluded_custom_audiences'] ?? []);
            if ($chosenAudiences !== []) {
                $warnings = [];
                $audiences ??= $this->audiences($account, $warnings);
                foreach ($chosenAudiences as $audience) {
                    if (! isset($audiences[$audience['id']])) {
                        $field = in_array($audience, $targeting['excluded_custom_audiences'] ?? [], true) ? 'excluded_audiences' : 'audiences';
                        $this->invalid($key.'.'.$field, 'Un público seleccionado dejó de estar disponible en la cuenta.');
                    }
                }
            }
            if (isset($step['form_id'])) {
                $this->assertForm($account, $step['page_id'], $step['form_id'], $key.'.form_id');
            }
            if (isset($step['creative_signature'])) {
                $creative = $this->availableResource($account, 'creative', $step['native']['creative']['creative_id'], $key.'.creative_id');
                if ($this->sourceSignature($creative) !== $step['creative_signature']) {
                    $this->invalid($key.'.creative_id', 'La creatividad reutilizada cambió. Vuelve a revisar el anuncio.');
                }
            }
            $identity = $step['creative']['object_story_spec'] ?? [];
            if (isset($identity['instagram_user_id']) && ! isset($this->meta->instagram($account, $step['page_id'])[$identity['instagram_user_id']])) {
                $this->invalid($key.'.instagram', 'La cuenta de Instagram dejó de estar vinculada a la página.');
            }
            foreach ($step['image_ids'] ?? [] as $hash) {
                if (! isset($checked['image:'.$hash])) {
                    $field = isset($identity['link_data']['child_attachments']) ? 'images' : 'image';
                    $this->availableResource($account, 'image', $hash, $key.'.'.$field);
                    $checked['image:'.$hash] = true;
                }
            }
            if (isset($identity['video_data']['video_id']) && ! isset($checked['video:'.$identity['video_data']['video_id']])) {
                $this->meta->verifyVideo($account, $identity['video_data']['video_id']);
                $checked['video:'.$identity['video_data']['video_id']] = true;
            }
            if (isset($step['phone_id']) && ! $account->customer->metaWhatsapps()->withoutGlobalScopes()->where('status', true)->where('phone_number_id', $step['phone_id'])->exists()) {
                $this->invalid($key.'.phone', 'El número de WhatsApp ya no está disponible para el cliente.');
            }
        }
    }

    private function group(array $input, string $path, array $campaign, array $parent, array $lookup): array
    {
        if (($campaign['buying_type'] ?? null) === 'RESERVED') {
            $this->invalid($path.'.destination', 'Configura los conjuntos de campañas de reserva en Meta Ads Manager.');
        }
        $budgetAtCampaign = (int) ($campaign['daily_budget'] ?? 0) > 0 || (int) ($campaign['lifetime_budget'] ?? 0) > 0;
        $data = $this->validate($input, $path, [
            'name' => 'required|string|max:120', 'destination' => ['required', Rule::in(array_keys(self::DESTINATIONS))],
            'goal' => ['required', Rule::in(array_keys(self::GOALS))], 'pixel' => ['nullable', Rule::in(array_keys($lookup['pixels']))],
            'event' => ['nullable', Rule::in(array_keys(self::EVENTS))], 'page' => ['nullable', Rule::in(array_keys($lookup['pages']))],
            'phone' => ['nullable', Rule::in(array_keys($lookup['phones']))], 'app_id' => 'nullable|digits_between:1,25', 'store_url' => 'nullable|url:http,https|max:2048',
            'budget_type' => [$budgetAtCampaign ? 'exclude' : 'required', Rule::in(['daily', 'total'])],
            'budget' => $budgetAtCampaign ? 'exclude' : 'required|string|max:20',
            'bid_cap' => 'nullable|string|max:20', 'start' => 'nullable|date_format:Y-m-d\TH:i', 'end' => 'nullable|date_format:Y-m-d\TH:i',
            'age_min' => 'nullable|integer|between:18,65', 'age_max' => 'nullable|integer|between:18,65',
            'gender' => ['nullable', Rule::in(['all', '1', '2'])], 'placement_mode' => 'required|in:automatic,manual',
            'placements' => 'required_if:placement_mode,manual|array|list|max:5', 'placements.*' => [Rule::in(array_keys(self::PLATFORMS))],
            'devices' => 'nullable|array|list|max:2', 'devices.*' => [Rule::in(['mobile', 'desktop'])],
            'audience_mode' => ['required', Rule::in(['automatic', 'manual'])],
            'audiences' => 'array|list|max:15', 'audiences.*' => ['distinct', Rule::in(array_keys($lookup['audiences'] ?? []))],
            'excluded_audiences' => 'array|list|max:15', 'excluded_audiences.*' => ['distinct', Rule::in(array_keys($lookup['audiences'] ?? []))],
        ] + MetaLocations::rules('', $lookup['countries']));
        $locations = array_filter(MetaLocations::native($data));
        MetaLocations::validateDistinctPins($locations['custom_locations'] ?? [], $path.'.locations');
        if ($locations === []) {
            $this->invalid($path.'.countries', 'Selecciona al menos un país o agrega un marcador.');
        }
        $destination = $data['destination'];
        $goal = $data['goal'];
        if (! in_array($goal, self::destinationGoals()[$destination], true)) {
            $this->invalid($path.'.goal', 'El objetivo de rendimiento no está disponible para este destino.');
        }
        $objectiveGoals = self::objectiveGoals()[$campaign['objective'] ?? ''] ?? null;
        if ($objectiveGoals !== null && ! in_array($goal, $objectiveGoals, true)) {
            $this->invalid($path.'.goal', 'El objetivo de rendimiento no es compatible con el objetivo de la campaña.');
        }
        if ($destination === 'ON_AD' && ($campaign['objective'] ?? null) !== 'OUTCOME_LEADS') {
            $this->invalid($path.'.destination', 'Los formularios instantáneos requieren el objetivo Clientes potenciales.');
        }
        $webConversion = $destination === 'WEBSITE' && in_array($goal, ['OFFSITE_CONVERSIONS', 'VALUE'], true);
        $appConversion = $destination === 'APP' && $goal === 'OFFSITE_CONVERSIONS';
        $missing = [];
        if ($webConversion && ! isset($data['pixel'])) {
            $missing[$path.'.pixel'] = 'Selecciona el dataset que recibe las conversiones del sitio web.';
        }
        if (($webConversion || $appConversion) && ! isset($data['event'])) {
            $missing[$path.'.event'] = 'Selecciona el evento que quieres optimizar.';
        }
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
        if (in_array($destination, ['ON_AD', 'WHATSAPP', 'MESSENGER', 'INSTAGRAM_DIRECT'], true) && ! filled($data['page'] ?? null)) {
            $this->invalid($path.'.page', 'Selecciona la página para este destino.');
        }
        if ($destination === 'WHATSAPP' && ! isset($data['phone'])) {
            $this->invalid($path.'.phone', 'Selecciona un número de WhatsApp del cliente.');
        }
        if ($destination === 'APP' && (! isset($data['app_id']) || ! isset($data['store_url']))) {
            $this->invalid($path.'.app_id', 'Indica la app y su enlace en la tienda.');
        }
        if (($data['budget_type'] ?? null) === 'total' && (! isset($data['start']) || ! isset($data['end']))) {
            $this->invalid($path.'.end', 'El presupuesto total del conjunto necesita fecha de inicio y de fin.');
        }
        if (isset($data['end']) && (CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['end'], config('app.timezone'))->isPast()
            || (isset($data['start']) && $data['end'] <= $data['start']))) {
            $this->invalid($path.'.end', 'La finalización debe estar en el futuro y ser posterior al inicio.');
        }
        if (isset($data['bid_cap']) && $budgetAtCampaign && ! in_array($campaign['bid_strategy'] ?? null, ['COST_CAP', 'LOWEST_COST_WITH_BID_CAP'], true)) {
            $this->invalid($path.'.bid_cap', 'La estrategia de puja de la campaña debe admitir un límite de costo o puja.');
        }
        if (isset($data['age_min'], $data['age_max']) && (int) $data['age_min'] > (int) $data['age_max']) {
            $this->invalid($path.'.age_max', 'La edad máxima debe ser igual o mayor que la mínima.');
        }
        $restricted = array_diff($campaign['special_ad_categories'] ?? [], ['NONE']);
        $usesDemographics = ! empty($data['age_min']) || ! empty($data['age_max']) || in_array($data['gender'] ?? 'all', ['1', '2'], true);
        if ($usesDemographics && $restricted !== []) {
            $fields = array_intersect_key($data, array_flip(['age_min', 'age_max', 'gender']));
            $fields = array_filter($fields, fn ($value) => filled($value) && $value !== 'all');
            throw ValidationException::withMessages(collect($fields)->mapWithKeys(fn ($value, $field) => [
                $path.'.'.$field => 'Deja este campo sin restricciones para la categoría especial de la campaña.',
            ])->all());
        }
        if (array_intersect($data['audiences'] ?? [], $data['excluded_audiences'] ?? [])) {
            $this->invalid($path.'.audiences', 'Un público no puede estar incluido y excluido al mismo tiempo.');
        }
        if ($goal === 'LEAD_GENERATION' && $data['placement_mode'] === 'manual'
            && in_array('instagram', $data['placements'] ?? [], true) && in_array('desktop', $data['devices'] ?? [], true)) {
            $message = 'Para captar clientes potenciales con este objetivo, quita Instagram de las ubicaciones o Computadores de los dispositivos.';
            throw ValidationException::withMessages([$path.'.placements' => $message, $path.'.devices' => $message]);
        }
        $targeting = ['geo_locations' => $locations, 'targeting_automation' => ['advantage_audience' => $data['audience_mode'] === 'automatic' ? 1 : 0]];
        foreach (['age_min', 'age_max'] as $field) {
            if (isset($data[$field])) {
                $targeting[$field] = (int) $data[$field];
            }
        }
        if (in_array($data['gender'] ?? 'all', ['1', '2'], true)) {
            $targeting['genders'] = [(int) $data['gender']];
        }
        foreach (['audiences' => 'custom_audiences', 'excluded_audiences' => 'excluded_custom_audiences'] as $field => $target) {
            if (! empty($data[$field])) {
                $targeting[$target] = array_map(fn ($id) => ['id' => $id], $data[$field]);
            }
        }
        foreach (['placements' => 'publisher_platforms', 'devices' => 'device_platforms'] as $field => $target) {
            if ($data['placement_mode'] === 'manual' && ! empty($data[$field])) {
                $targeting[$target] = $data[$field];
            }
        }
        $page = $data['page'] ?? null;
        $promoted = array_filter([
            'page_id' => $webConversion ? null : $page,
            'pixel_id' => ($destination === 'WEBSITE' || $goal === 'QUALITY_LEAD') ? ($data['pixel'] ?? null) : null,
            'custom_event_type' => ($destination === 'WEBSITE' && isset($data['pixel'])) || $appConversion ? ($data['event'] ?? null) : null,
            'whats_app_business_phone_number_id' => $destination === 'WHATSAPP' ? ($data['phone'] ?? null) : null,
            'application_id' => $destination === 'APP' ? ($data['app_id'] ?? null) : null,
            'object_store_url' => $destination === 'APP' ? ($data['store_url'] ?? null) : null,
        ]);
        $native = ['name' => $data['name'], 'destination_type' => $destination, 'optimization_goal' => $goal, 'billing_event' => 'IMPRESSIONS', 'targeting' => $targeting];
        if ($promoted !== []) {
            $native['promoted_object'] = $promoted;
        }
        if (! $budgetAtCampaign) {
            $native[$data['budget_type'] === 'daily' ? 'daily_budget' : 'lifetime_budget'] = $this->money($data['budget'], $lookup['currency'], $path.'.budget');
        }
        if (isset($data['bid_cap'])) {
            $native['bid_amount'] = $this->money($data['bid_cap'], $lookup['currency'], $path.'.bid_cap');
            if (! $budgetAtCampaign) {
                $native['bid_strategy'] = 'COST_CAP';
            }
        }
        foreach (['start' => 'start_time', 'end' => 'end_time'] as $key => $field) {
            if (isset($data[$key])) {
                $native[$field] = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data[$key], config('app.timezone'))->toIso8601String();
            }
        }
        $step = $this->step('group', $native, $page, $parent, array_filter([
            'Destino' => self::DESTINATIONS[$destination], 'Objetivo' => self::GOALS[$goal],
            'Dataset' => $lookup['pixels'][$promoted['pixel_id'] ?? ''] ?? null, 'Evento' => self::EVENTS[$promoted['custom_event_type'] ?? ''] ?? null, 'Página' => $lookup['pages'][$page] ?? null,
            'WhatsApp' => $lookup['phones'][$data['phone'] ?? ''] ?? null, 'App' => $data['store_url'] ?? null,
            'Presupuesto' => $budgetAtCampaign ? 'Presupuesto de campaña' : ($data['budget_type'] === 'daily' ? 'Diario ' : 'Total ').$data['budget'].' '.$lookup['currency']['code'],
            'Costo por resultado' => isset($data['bid_cap']) ? $data['bid_cap'].' '.$lookup['currency']['code'] : null,
            'Inicio' => $data['start'] ?? null, 'Fin' => $data['end'] ?? null,
            'Países' => implode(', ', array_map(fn ($id) => $lookup['countries'][$id], $data['countries'] ?? [])),
            'Marcadores' => implode(' · ', array_map(MetaLocations::pinLabel(...), $locations['custom_locations'] ?? [])),
            'Edad' => isset($data['age_min']) || isset($data['age_max']) ? ($data['age_min'] ?? '18').' a '.($data['age_max'] ?? '65+') : null,
            'Sexo' => ['all' => 'Todos', '1' => 'Hombres', '2' => 'Mujeres'][$data['gender'] ?? 'all'],
            'Público' => $data['audience_mode'] === 'automatic' ? 'Advantage+' : 'Manual',
            'Públicos incluidos' => implode(', ', array_map(fn ($id) => $lookup['audiences'][$id], $data['audiences'] ?? [])),
            'Públicos excluidos' => implode(', ', array_map(fn ($id) => $lookup['audiences'][$id], $data['excluded_audiences'] ?? [])),
            'Ubicaciones' => empty($targeting['publisher_platforms']) ? 'Automáticas' : implode(', ', array_map(fn ($id) => self::PLATFORMS[$id], $targeting['publisher_platforms'])),
            'Dispositivos' => isset($targeting['device_platforms']) ? implode(', ', array_map(fn ($id) => $id === 'desktop' ? 'Computador' : 'Móvil', $targeting['device_platforms'])) : null,
        ]));

        return $step + ['phone_id' => $promoted['whats_app_business_phone_number_id'] ?? null];
    }

    public static function destinationGoals(): array
    {
        return [
            'WEBSITE' => ['OFFSITE_CONVERSIONS', 'VALUE', 'LINK_CLICKS', 'LANDING_PAGE_VIEWS', 'REACH', 'IMPRESSIONS', 'AD_RECALL_LIFT'],
            'ON_AD' => ['LEAD_GENERATION', 'QUALITY_LEAD'], 'WHATSAPP' => ['CONVERSATIONS', 'LINK_CLICKS'],
            'MESSENGER' => ['CONVERSATIONS', 'LINK_CLICKS'], 'INSTAGRAM_DIRECT' => ['CONVERSATIONS', 'LINK_CLICKS'],
            'APP' => ['APP_INSTALLS', 'OFFSITE_CONVERSIONS', 'LINK_CLICKS'],
        ];
    }

    public static function objectiveGoals(): array
    {
        return [
            'OUTCOME_AWARENESS' => ['REACH', 'IMPRESSIONS', 'AD_RECALL_LIFT'],
            'OUTCOME_TRAFFIC' => ['LINK_CLICKS', 'LANDING_PAGE_VIEWS', 'REACH', 'IMPRESSIONS'],
            'OUTCOME_ENGAGEMENT' => ['CONVERSATIONS', 'OFFSITE_CONVERSIONS', 'LINK_CLICKS', 'LANDING_PAGE_VIEWS', 'REACH', 'IMPRESSIONS'],
            'OUTCOME_LEADS' => ['LEAD_GENERATION', 'QUALITY_LEAD', 'CONVERSATIONS', 'OFFSITE_CONVERSIONS', 'LINK_CLICKS', 'LANDING_PAGE_VIEWS', 'REACH', 'IMPRESSIONS'],
            'OUTCOME_SALES' => ['OFFSITE_CONVERSIONS', 'VALUE', 'CONVERSATIONS', 'LINK_CLICKS', 'LANDING_PAGE_VIEWS', 'REACH', 'IMPRESSIONS'],
            'OUTCOME_APP_PROMOTION' => ['APP_INSTALLS', 'OFFSITE_CONVERSIONS', 'LINK_CLICKS'],
        ];
    }

    private function audiences(AdvertisingAccount $account, array &$warnings): array
    {
        if ($this->accounts->hasOtherMetaAccountCustomers($account)) {
            $warnings['audiences'] = 'Los públicos personalizados requieren una cuenta exclusiva del cliente.';

            return [];
        }
        try {
            return $this->meta->customAudiences($account);
        } catch (AdvertisingApiException $exception) {
            $warnings['audiences'] = $exception->getMessage();

            return [];
        }
    }

    private function ad(AdvertisingAccount $account, array $input, string $path, array $parent, array $group, array $lookup, ?array $media, ?string $groupPage = null): array
    {
        $destination = $group['destination_type'] ?? null;
        $data = $this->validate($input, $path, [
            'name' => 'required|string|max:120', 'page' => ['required', Rule::in(array_keys($lookup['pages']))],
            'format' => ['required', Rule::in(['image', 'video', 'existing', 'carousel'])],
            'creative_id' => 'nullable|required_if:format,existing|digits_between:1,25',
            'image' => 'nullable|string|regex:/^[a-fA-F0-9]{32}$/D',
            'images' => 'array|list|max:10', 'images.*' => 'required|string|distinct|regex:/^[a-fA-F0-9]{32}$/D',
            'video' => 'nullable|required_if:format,video|digits_between:1,25',
            'url' => 'nullable|url:http,https|max:2048', 'display_url' => 'nullable|string|max:255',
            'form_id' => 'nullable|digits_between:1,25', 'text' => 'nullable|string|max:5000',
            'title' => 'nullable|string|max:255', 'description' => 'nullable|string|max:500',
            'cta' => ['nullable', Rule::in(array_keys(self::CALLS))], 'url_tags' => 'nullable|string|max:2048',
            'conversion_domain' => 'nullable|string|max:253|regex:/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/iD',
            'instagram' => 'nullable|digits_between:1,25',
        ]);
        $page = $data['page'];
        $groupPage ??= $group['promoted_object']['page_id'] ?? null;
        if ($groupPage !== null && (string) $groupPage !== $page) {
            $this->invalid($path.'.page', 'Usa la misma página que configuraste en el conjunto.');
        }
        $summary = ['Página de Facebook' => $lookup['pages'][$page]];
        $native = ['name' => $data['name']];
        if ($data['format'] !== 'image' && $media !== null) {
            $this->invalid($path.'.image', 'El archivo adjunto solo se usa para anuncios de imagen.');
        }
        if ($data['format'] === 'existing') {
            if ($destination === 'ON_AD' || in_array($destination, ['WHATSAPP', 'MESSENGER', 'INSTAGRAM_DIRECT'], true)) {
                $this->invalid($path.'.format', 'Configura una creatividad nueva para confirmar el formulario o canal de mensajes que se usará.');
            }
            $row = $this->availableResource($account, 'creative', $data['creative_id'], $path.'.creative_id');
            if ($this->creativePage($row['data']) !== $page) {
                $this->invalid($path.'.creative_id', 'El material creativo debe pertenecer a la página seleccionada.');
            }
            $native['creative'] = ['creative_id' => $row['id']];

            return $this->step('ad', $native, $page, $parent, $summary + ['Contenido' => $row['name'].' ('.$row['id'].')'])
                + ['creative_signature' => $this->sourceSignature($row)];
        }
        if (! isset(self::DESTINATIONS[$destination])) {
            $this->invalid($path.'.format', 'Para este conjunto usa una creatividad existente o completa el anuncio en Meta.');
        }
        if (preg_match('/@\[\d+\]/', $data['text'] ?? '')) {
            $this->invalid($path.'.text', 'Completa la mención de página directamente en Meta Ads Manager.');
        }
        if ($data['format'] === 'carousel' && ($destination !== 'WEBSITE' || count($data['images'] ?? []) < 2)) {
            $this->invalid($path.'.images', 'La secuencia requiere un sitio web y al menos dos imágenes de la cuenta.');
        }
        $form = null;
        $cta = $data['cta'] ?? 'LEARN_MORE';
        $ctaLabel = self::CALLS[$cta];
        $url = $data['url'] ?? null;
        $value = [];
        if ($destination === 'ON_AD') {
            $form = $data['form_id'] ?? $this->invalid($path.'.form_id', 'Selecciona un formulario instantáneo de la página.');
            $formName = $this->assertForm($account, $page, $form, $path.'.form_id');
            if (! in_array($cta, self::FORM_CALLS, true)) {
                $this->invalid($path.'.cta', 'Selecciona una llamada a la acción compatible con formularios instantáneos.');
            }
            $value = ['lead_gen_form_id' => $form];
            $url = 'https://fb.me/';
        } elseif (in_array($destination, ['WHATSAPP', 'MESSENGER', 'INSTAGRAM_DIRECT'], true)) {
            [$cta, $app] = match ($destination) {
                'WHATSAPP' => ['WHATSAPP_MESSAGE', 'WHATSAPP'],
                'MESSENGER' => ['MESSAGE_PAGE', 'MESSENGER'],
                'INSTAGRAM_DIRECT' => ['INSTAGRAM_MESSAGE', 'INSTAGRAM'],
            };
            $ctaLabel = 'Enviar mensaje · '.self::DESTINATIONS[$destination];
            $phoneId = (string) ($group['promoted_object']['whats_app_business_phone_number_id'] ?? '');
            $phone = $lookup['phones'][$phoneId] ?? null;
            if ($destination === 'WHATSAPP' && $phone === null) {
                $this->invalid($path.'.page', 'El número del conjunto debe estar activo y asignado al cliente.');
            }
            $url = match ($destination) {
                'WHATSAPP' => 'https://wa.me/'.ltrim($phone, '+'),
                'MESSENGER' => 'https://m.me/'.$page,
                'INSTAGRAM_DIRECT' => 'https://ig.me/',
            };
            $value = array_filter(['app_destination' => $app, 'link' => $url, 'whatsapp_number' => $phone]);
        } else {
            $url = $destination === 'APP' ? ($group['promoted_object']['object_store_url'] ?? null) : $url;
            if (! $url) {
                $this->invalid($path.'.url', 'Indica la URL de destino.');
            }
            $value = ['link' => $url];
        }
        $identity = ['page_id' => $page];
        if (isset($data['instagram'])) {
            $instagramName = $this->meta->instagram($account, $page)[$data['instagram']] ?? null;
            if ($instagramName === null) {
                $this->invalid($path.'.instagram', 'La cuenta de Instagram debe estar vinculada a la página seleccionada.');
            }
            $identity['instagram_user_id'] = $data['instagram'];
        } elseif ($destination === 'INSTAGRAM_DIRECT') {
            $this->invalid($path.'.instagram', 'Selecciona la cuenta que recibirá los mensajes de Instagram.');
        }
        $action = ['type' => $cta, 'value' => $value];
        $image = $data['image'] ?? null;
        $format = $data['format'];
        $mediaNames = [];
        foreach ($format === 'carousel' ? $data['images'] : array_filter([$media === null ? $image : null]) as $hash) {
            $asset = $this->availableResource($account, 'image', $hash, $path.($format === 'carousel' ? '.images' : '.image'));
            $mediaNames[$hash] = $asset['name'];
        }
        if ($format === 'video') {
            $this->meta->verifyVideo($account, $data['video']);
            $identity['video_data'] = array_filter([
                'video_id' => $data['video'], 'title' => $data['title'] ?? null, 'message' => $data['text'] ?? null,
                'link_description' => $data['description'] ?? null, 'image_hash' => $image, 'call_to_action' => $action,
            ]);
        } else {
            if ($format === 'image' && $media === null && $image === null) {
                $this->invalid($path.'.image', 'Selecciona o sube una imagen para el anuncio.');
            }
            $identity['link_data'] = array_filter([
                'link' => $url, 'message' => $data['text'] ?? null, 'name' => $data['title'] ?? null,
                'description' => $data['description'] ?? null, 'image_hash' => $format === 'image' && $media === null ? $image : null,
                'caption' => $destination === 'WEBSITE' ? ($data['display_url'] ?? null) : null, 'call_to_action' => $action,
            ]);
            if ($format === 'carousel') {
                $identity['link_data']['child_attachments'] = array_map(fn ($hash) => ['link' => $url, 'image_hash' => $hash], $data['images']);
                $identity['link_data']['multi_share_end_card'] = false;
            }
        }
        if (isset($data['conversion_domain']) && $destination === 'WEBSITE') {
            $native['conversion_domain'] = $data['conversion_domain'];
        }
        $creative = ['name' => $data['name'], 'object_story_spec' => $identity];
        if (isset($data['url_tags']) && $destination === 'WEBSITE') {
            $creative['url_tags'] = $data['url_tags'];
        }
        $step = $this->step('ad', $native, $page, $parent, $summary + array_filter([
            'Destino' => self::DESTINATIONS[$destination], 'URL' => in_array($destination, ['WEBSITE', 'APP'], true) ? $url : null,
            'Formulario' => $formName ?? null, 'Formato' => ['image' => 'Imagen', 'video' => 'Video', 'carousel' => 'Secuencia'][$format],
            'Recursos' => $media['name'] ?? ($format === 'video' ? 'Video '.$data['video'].($image ? ' · '.$mediaNames[$image] : '') : implode(', ', $mediaNames)),
            'Texto principal' => $data['text'] ?? null, 'Título' => $data['title'] ?? null, 'Descripción' => $data['description'] ?? null,
            'Llamada a la acción' => $ctaLabel, 'Instagram' => $instagramName ?? null,
            'Enlace visible' => $identity['link_data']['caption'] ?? null, 'Parámetros de URL' => $creative['url_tags'] ?? null,
            'Dominio de conversión' => $native['conversion_domain'] ?? null,
        ]));

        return $step + ['form_id' => $form, 'creative' => $creative, 'media' => $media['bytes'] ?? null, 'image_ids' => array_keys($mediaNames)];
    }

    private function assertForm(AdvertisingAccount $account, string $page, string $id, string $field): string
    {
        $local = MetaForm::withoutGlobalScopes()->where('customer_id', $account->customer->id)->where('meta_form_id', $id)
            ->where('meta_status', 'ACTIVE')->whereHas('page', fn ($query) => $query->withoutGlobalScopes()->where('meta_page_id', $page))->first();
        $pageModel = $this->accounts->pages($account->customer)->first(fn ($item) => (string) $item->meta_page_id === $page);
        if (! $local || ! $pageModel) {
            $this->invalid($field, 'El formulario debe estar activo y asignado al cliente y a la página seleccionada.');
        }
        $scoped = new AdvertisingAccount($account->customer, 'meta', $account->id, $account->label, $pageModel);
        $remote = $this->meta->find($scoped, 'form', $id);
        if ($remote['status'] !== 'ACTIVE') {
            $this->invalid($field, 'El formulario dejó de estar activo en Meta.');
        }

        return $remote['name'];
    }

    private function step(string $resource, array $native, ?string $page, ?array $parent = null, array $summary = [], ?array $copy = null): array
    {
        return ['resource' => $resource, 'native' => $native, 'page_id' => $page, 'parent' => $parent, 'summary' => $summary, 'copy' => $copy];
    }

    public function summary(array $plan): array
    {
        $summary = [];
        foreach ($plan['steps'] as $key => $step) {
            $summary[] = [
                'step' => $key, 'resource' => $step['resource'], 'name' => $step['native']['name'],
                'parent' => $step['parent']['name'] ?? ($plan['steps'][$step['parent']['step'] ?? '']['native']['name'] ?? null),
                'parent_step' => $step['parent']['step'] ?? null, 'settings' => $step['summary'],
                'parent_id' => $step['parent']['id'] ?? null,
            ];
        }

        return $summary;
    }

    private function stepAccount(User $actor, AdvertisingAccount $account, ?string $page): AdvertisingAccount
    {
        if ($page === null || $page === (string) $account->page?->meta_page_id) {
            return $account;
        }
        $scoped = $this->accounts->resolve($actor, $account->customer->id, 'meta', $account->id, $page);
        $this->accounts->authorizeWrite($actor, $scoped);

        return $scoped;
    }

    private function validate(array $input, string $path, array $rules): array
    {
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($messages, $key) => [$path.'.'.$key => $messages])->all());
        }

        return $validator->validated();
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function money(string $amount, array $currency, string $field): string
    {
        $amount = str_replace(',', '.', trim($amount));
        $places = $currency['decimals'];
        $fraction = $places > 0 ? '(?:\.\d{1,'.$places.'})?' : '';
        if (! preg_match('/^\d{1,14}'.$fraction.'$/D', $amount) || (float) $amount <= 0) {
            $this->invalid($field, "Ingresa un importe positivo en {$currency['code']} con hasta {$places} decimales, sin separadores de miles.");
        }
        [$whole, $decimal] = array_pad(explode('.', $amount, 2), 2, '');

        return ltrim($whole.str_pad($decimal, $places, '0'), '0');
    }

    private function available(array $row, string $field): void
    {
        if (in_array($row['status'], ['DELETED', 'ARCHIVED'], true)) {
            $this->invalid($field, 'El recurso está archivado o eliminado.');
        }
    }

    private function availableResource(AdvertisingAccount $account, string $resource, string $id, string $field): array
    {
        try {
            $row = $this->meta->find($account, $resource, $id);
        } catch (NotFoundHttpException) {
            $this->invalid($field, 'El recurso seleccionado ya no está disponible en esta cuenta. Selecciona uno disponible.');
        }
        $this->available($row, $field);

        return $row;
    }

    private function parentSignature(array $row): string
    {
        $budgetAtCampaign = ! empty($row['data']['daily_budget']) || ! empty($row['data']['lifetime_budget']);

        return $this->signature(array_intersect_key($row['data'], array_flip(['id', 'objective', 'buying_type', 'bid_strategy', 'special_ad_categories', 'destination_type', 'promoted_object']))
            + ['budget_at_campaign' => $budgetAtCampaign, 'available' => ! in_array($row['status'], ['DELETED', 'ARCHIVED'], true)]);
    }

    private function sourceSignature(array $row): string
    {
        return $this->signature(array_diff_key($row['data'], ['effective_status' => true]));
    }

    private function signature(array $data): string
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = $this->signature($value);
            }
        }
        ksort($data);

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function creativePage(array $creative): ?string
    {
        $page = data_get($creative, 'object_story_spec.page_id') ?? explode('_', (string) ($creative['object_story_id'] ?? ''), 2)[0];

        return ctype_digit((string) $page) ? (string) $page : null;
    }

    private function campaignSummary(AdvertisingAccount $account, array $values, array $lookup): array
    {
        $summary = ['Categorías de anuncios especiales' => 'Ninguna'];
        foreach ($this->campaignForm->viewData($account)['sections'] as $fields) {
            foreach ($fields as $key => $field) {
                if (in_array($key, ['name', 'categories'], true) || ! filled($values[$key] ?? null) || collect($field['when'])->contains(fn ($allowed, $dependency) => array_intersect($allowed, array_filter((array) ($values[$dependency] ?? []), 'is_scalar')) === [])) {
                    continue;
                }
                $options = $field['options'];
                $labels = array_map(fn ($id) => $options[$id] ?? $id, array_filter((array) $values[$key], 'is_scalar'));
                if ($labels !== []) {
                    $summary[$field['label']] = implode(', ', $labels);
                }
            }
        }

        return $summary + ['Moneda' => $lookup['currency']['code']];
    }
}
