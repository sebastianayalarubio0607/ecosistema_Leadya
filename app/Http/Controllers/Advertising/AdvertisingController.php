<?php

namespace App\Http\Controllers\Advertising;

use App\Http\Controllers\Controller;
use App\Models\AdvertisingOperation;
use App\Services\Advertising\AdvertisingAccount;
use App\Services\Advertising\AdvertisingAccounts;
use App\Services\Advertising\AdvertisingApiException;
use App\Services\Advertising\AdvertisingEditor;
use App\Services\Advertising\AdvertisingOperations;
use App\Services\Advertising\CampaignAccountCatalog;
use App\Services\Advertising\CampaignCreationForm;
use App\Services\Advertising\MetaLocations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdvertisingController extends Controller
{
    public function __construct(
        private AdvertisingAccounts $accounts,
        private AdvertisingEditor $editor,
        private AdvertisingOperations $operations,
        private CampaignCreationForm $campaignForm,
        private CampaignAccountCatalog $catalog,
    ) {}

    public function index(Request $request): View
    {
        $customers = $this->accounts->customers($request->user());
        $customerId = $request->query('customer_id', $customers->first()?->id);
        abort_if($customerId !== null && (! is_scalar($customerId) || ! ctype_digit((string) $customerId)), 422);
        $customer = $customers->firstWhere('id', $customerId);
        abort_if($customerId !== null && ! $customer, 403);
        $accounts = $customer ? $this->accounts->accounts($customer) : collect();
        $connection = $request->query('connection', $accounts->first() ? $accounts->first()->platform.':'.$accounts->first()->id : null);
        $account = null;
        $resources = $pages = [];
        $context = [];
        $listing = ['rows' => [], 'next' => null];
        $error = null;
        $recent = collect();
        if ($connection !== null) {
            [$account, $resource, $context] = $this->context($request, ['customer_id' => $customerId, 'connection' => $connection]);
            $resources = $this->editor->resources($account->platform);
            $pages = $account->platform === 'meta' ? $this->accounts->pages($account->customer) : [];
            $filters = $request->validate(['cursor' => 'nullable|string|max:4096', 'find_id' => ['nullable', 'regex:/^[0-9A-Za-z_~]{1,120}$/D']]);
            $provider = $this->operations->provider($account->platform);
            try {
                $listing = isset($filters['find_id'])
                    ? ['rows' => [$provider->find($account, $resource, $filters['find_id'])], 'next' => null]
                    : $provider->listing($account, $resource, $filters['cursor'] ?? null, $context['parent_id'] ?? null);
            } catch (AdvertisingApiException $exception) {
                $error = $exception->getMessage();
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                $error = 'No se encontró el recurso en la cuenta o página seleccionada.';
            }
            $actor = $request->user();
            $canAudit = $actor->hasPermission('leadsya.gestion_publicitaria.auditoria');
            $recent = $this->visibleOperations($request)->whereNull('log_id')
                ->where(function (Builder $query) use ($actor, $canAudit): void {
                    $query->where('actor_user_id', $actor->id);
                    if ($canAudit) {
                        $query->orWhereHas('attempts', fn (Builder $attempts) => $attempts->where('actor_user_id', $actor->id));
                    }
                })
                ->with(['attempts' => fn ($query) => $query->when(! $canAudit, fn ($attempts) => $attempts->where('actor_user_id', $actor->id))])
                ->where('customer_id', $account->customer->id)->where('account', $account->id)->where('platform', $account->platform)
                ->latest('updated_at')->limit(6)->get();
        }

        return view('advertising.index', compact('customers', 'customer', 'accounts', 'account', 'resources', 'pages', 'context', 'listing', 'error', 'recent') + $this->nav($request));
    }

    public function create(Request $request): View|RedirectResponse
    {
        [$account, $resource, $context] = $this->context($request);
        if ($account->platform === 'meta' && in_array($resource, ['campaign', 'group', 'ad'], true)) {
            return redirect()->route('advertising.meta-compose', $context);
        }

        return $this->form($request, null);
    }

    public function show(Request $request, string $id): View|RedirectResponse
    {
        [$account, $resource, $context] = $this->context($request);
        try {
            $row = $this->operations->provider($account->platform)->find($account, $resource, $id, formFields: true);
        } catch (AdvertisingApiException $exception) {
            return redirect()->route('advertising.index', $context)->withErrors(['provider' => $exception->getMessage()]);
        }
        $row['data'] = $this->operations->redact($row['data']);
        $title = $this->editor->resources($account->platform)[$resource];
        $fields = $this->editor->fields($account->platform, $resource, true);
        $currency = $this->editor->hasMoneyFields($fields) ? $this->catalog->currencyFor($account) : null;
        $settings = $this->editor->details($account->platform, $resource, $row['data'], $currency);

        return view('advertising.show', compact('account', 'resource', 'context', 'row', 'title', 'settings') + $this->nav($request));
    }

    public function edit(Request $request, string $id): View|RedirectResponse
    {
        try {
            return $this->form($request, $id);
        } catch (AdvertisingApiException $exception) {
            [, , $context] = $this->context($request);

            return redirect()->route('advertising.index', $context)->withErrors(['provider' => $exception->getMessage()]);
        }
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->submit($request, 'create');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return $this->submit($request, 'update', $id);
    }

    public function activate(Request $request, string $id): RedirectResponse
    {
        return $this->submit($request, 'activate', $id);
    }

    public function pause(Request $request, string $id): RedirectResponse
    {
        return $this->submit($request, 'pause', $id);
    }

    public function remove(Request $request, string $id): RedirectResponse
    {
        return $this->submit($request, 'remove', $id);
    }

    public function external(Request $request): RedirectResponse
    {
        [$account, $resource] = $this->context($request);
        $data = $request->validate([
            'operation_id' => 'required|uuid',
            'resource_id' => ['nullable', 'regex:/^[0-9A-Za-z_~]{1,120}$/D'],
            'option' => 'nullable|string|max:180',
        ]);
        $reason = 'El usuario solicitó continuar la configuración en la plataforma original.';
        if (filled($data['option'] ?? null)) {
            $reason .= ' Opción: '.$data['option'].'.';
        }
        $this->operations->recordExternal($request->user(), $account, $resource, $data['resource_id'] ?? null, $data['operation_id'], $reason);

        return redirect()->away($account->externalUrl(), 303);
    }

    public function audit(Request $request): View
    {
        $customer = $request->validate(['customer_id' => 'nullable|integer|min:1'])['customer_id'] ?? null;
        if ($customer !== null) {
            $request->user()->customerFilter((int) $customer);
        }
        $records = $this->visibleOperations($request)->whereNull('log_id')->with('attempts')
            ->when($customer, fn ($query) => $query->where('customer_id', $customer))->latest('updated_at')->paginate(30)->withQueryString();

        return view('advertising.activity', ['records' => $records, 'isAlerts' => false] + $this->nav($request));
    }

    public function alerts(Request $request): View
    {
        $records = $this->alertQuery($request)->latest('alert_at')->paginate(30);

        return view('advertising.activity', ['records' => $records, 'isAlerts' => true] + $this->nav($request));
    }

    public function readAlert(Request $request, string $id): RedirectResponse
    {
        $this->alertQuery($request)->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('advertising.alerts');
    }

    private function form(Request $request, ?string $id): View
    {
        [$account, $resource, $context] = $this->context($request);
        $creating = $id === null;
        abort_unless($this->editor->supports($account->platform, $resource, $creating ? 'create' : 'update'), 422);
        abort_if($resource === 'form' && ! $account->page, 422, 'Selecciona la página titular del formulario.');
        $provider = $this->operations->provider($account->platform);
        $row = $creating ? null : $provider->find($account, $resource, $id, formFields: true);
        $snapshot = $row ? $this->operations->snapshot($row['data']) : null;
        if ($row) {
            $row['data'] = $this->operations->redact($row['data']);
        }
        $campaignForm = $creating && $resource === 'campaign' ? $this->campaignForm->viewData($account) : null;
        $fields = $campaignForm === null ? $this->editor->fields($account->platform, $resource, $creating) : [];
        $currency = $campaignForm['currency'] ?? ($this->editor->hasMoneyFields($fields) ? $this->catalog->currencyFor($account) : null);
        $initial = $row ? $this->editor->defaults($account->platform, $resource, $row['data'], $currency) : [];
        if ($account->platform === 'google' && $resource === 'campaign' && ! $creating) {
            unset($fields[! empty($initial['total_budget']) ? 'budget' : 'total_budget']);
        }
        if ($account->platform === 'google' && $resource === 'ad' && ! $creating && $row['type'] !== 'RESPONSIVE_SEARCH_AD') {
            unset($fields['headlines'], $fields['descriptions']);
        }
        $geo = $account->platform === 'meta' && $resource === 'group' ? MetaLocations::current($row['data']['targeting'] ?? []) : null;
        $resources = $this->editor->resources($account->platform);
        $parentField = match ($this->editor->parentKind($resource)) {
            'campaign' => $account->platform === 'meta' ? 'campaign_id' : 'campaign',
            'group' => $account->platform === 'meta' ? 'adset_id' : 'adGroup',
            'asset-group' => 'assetGroup',
            default => null,
        };

        return view('advertising.edit', compact('account', 'resource', 'context', 'creating', 'row', 'snapshot', 'fields', 'resources', 'parentField', 'campaignForm', 'currency', 'initial', 'geo') + $this->nav($request));
    }

    private function submit(Request $request, string $action, ?string $id = null): RedirectResponse
    {
        [$account, $resource, $context] = $this->context($request);
        if ($account->platform === 'meta' && $action === 'create' && in_array($resource, ['campaign', 'group', 'ad'], true)) {
            return redirect()->route('advertising.meta-compose', $context)->withErrors(['meta' => 'Revisa y confirma la creación desde el editor de Meta.']);
        }
        abort_if($id !== null && ! preg_match('/^[0-9A-Z_~]{1,120}$/D', $id), 404);
        $creatingCampaign = $resource === 'campaign' && $action === 'create';
        $supportsGeo = $account->platform === 'meta' && $resource === 'group' && $action === 'update' && $request->input('structured') === '1';
        $data = $request->validate([
            'operation_id' => 'required|uuid',
            'snapshot' => $action === 'update' ? 'required|string|size:64' : 'prohibited',
            'values' => $creatingCampaign ? 'prohibited' : 'nullable|array|max:30',
            'structured' => $creatingCampaign ? 'prohibited' : 'nullable|in:1',
            'advanced' => $creatingCampaign || $request->input('structured') === '1' ? 'prohibited' : 'nullable|string|max:950000',
            'geo' => $supportsGeo ? 'nullable|array:edited,countries,locations,remove' : 'prohibited',
            'geo.edited' => 'required_with:geo|in:1',
            'campaign' => $creatingCampaign ? 'required|array|max:40' : 'prohibited',
            'campaign_currency_signature' => $creatingCampaign ? 'required|string|size:64' : 'prohibited',
            'media' => $action === 'create' && in_array($resource, ['image', 'asset'], true) ? 'nullable|file|mimes:jpg,jpeg,png,gif|image|max:4096' : 'prohibited',
            'confirm' => $action === 'remove' ? 'accepted' : 'nullable',
        ] + ($supportsGeo ? MetaLocations::editRules() : []));
        $command = array_intersect_key($data, array_flip(['advanced', 'values', 'snapshot', 'campaign', 'structured', 'geo']));
        if ($creatingCampaign) {
            $payload = $this->campaignForm->payload($account, $command['campaign'], currencySignature: $data['campaign_currency_signature']);
            $command['campaign_currency'] = $payload['currency'];
        } elseif (isset($data['structured'])) {
            $creating = $action === 'create';
            try {
                $before = $creating ? null : $this->operations->provider($account->platform)->find($account, $resource, $id, formFields: true)['data'];
            } catch (AdvertisingApiException $exception) {
                return back()->withErrors(['provider' => $exception->getMessage()])->withInput();
            }
            if ($before !== null && ! hash_equals($data['snapshot'], $this->operations->snapshot($before))) {
                return redirect()->route('advertising.edit', ['id' => $id] + $context)->withErrors(['values' => 'El recurso cambió desde que abriste el editor. Revisa la configuración actual antes de guardar.']);
            }
            $fields = $this->editor->fields($account->platform, $resource, $creating);
            $filled = array_filter($data['values'] ?? [], fn ($value) => filled($value));
            $currency = $this->editor->hasMoneyFields(array_intersect_key($fields, $filled)) ? $this->catalog->currencyFor($account) : null;
            $payload = $this->editor->payload($account->platform, $resource, $creating, null, $data['values'] ?? [], $account, $currency, $before, true, $data['geo'] ?? null);
            if ($payload['native'] === [] && $payload['values'] === [] && ! isset($data['media'])) {
                return back()->withErrors(['values' => 'Indica al menos un cambio en el formulario.'])->withInput();
            }
            if ($supportsGeo && isset($payload['native']['targeting'])) {
                $this->operations->authorize($request->user(), $account, $resource, $action);
                try {
                    $this->operations->provider('meta')->validateAdSetUpdate($account, $id, $payload, $before);
                } catch (AdvertisingApiException $exception) {
                    $errors = MetaLocations::isConflict($exception->diagnostic)
                        ? ['geo' => 'Meta detectó ubicaciones en conflicto (100 / 1487756). '.MetaLocations::conflictGuidance()]
                        : ['provider' => $exception->diagnostic['user_message'] ?? $exception->getMessage()];

                    return back()->withErrors($errors)->withInput();
                }
            }
            $command['form_currency'] = $currency;
        } else {
            $payload = $this->editor->payload($account->platform, $resource, $action === 'create', $command['advanced'] ?? null, $command['values'] ?? []);
            if ($account->platform === 'meta' && $resource === 'campaign'
                && array_intersect_key($payload['native'], array_flip(['special_ad_categories', 'special_ad_category_country'])) !== []) {
                return back()->withErrors(['values' => 'Los cambios de categoría se hacen en Meta Ads Manager.'])->withInput();
            }
        }
        if (isset($data['media'])) {
            $command['media'] = base64_encode($data['media']->get());
        }
        $operation = $this->operations->enqueue($request->user(), $account, $resource, $action, $id, $data['operation_id'], $command);

        return redirect()->route('advertising.index', $context)->with('status', $operation->status === 'queued' ? 'Operación enviada. Consulta su resultado en Actividad reciente.' : 'Consulta el resultado en Actividad reciente.');
    }

    private function context(Request $request, array $defaults = []): array
    {
        abort_unless($request->user()->hasPermission('leadsya.gestion_publicitaria.ver'), 403);
        $input = validator($request->query() + $defaults, [
            'customer_id' => 'required|integer|min:1',
            'connection' => ['required', 'regex:/^(meta|google):\d{1,30}$/D'],
            'resource' => ['nullable', 'regex:/^[a-z-]{1,40}$/D'],
            'page' => ['nullable', 'regex:/^\d{1,30}$/D'],
            'parent_id' => ['nullable', 'regex:/^\d{1,30}$/D'],
        ])->validate();
        [$platform, $id] = explode(':', $input['connection'], 2);
        $resource = $input['resource'] ?? 'campaign';
        abort_unless(isset($this->editor->resources($platform)[$resource]), 404);
        $account = $this->accounts->resolve($request->user(), (int) $input['customer_id'], $platform, $id, $input['page'] ?? null);

        return [$account, $resource, ['customer_id' => $account->customer->id, 'connection' => $input['connection'], 'resource' => $resource]
            + array_intersect_key($input, array_flip(['page', 'parent_id']))];
    }

    private function alertQuery(Request $request): Builder
    {
        return $this->visibleOperations($request)->where('actor_user_id', $request->user()->id)->whereNotNull('alert_at');
    }

    private function visibleOperations(Request $request): Builder
    {
        $actor = $request->user();

        return AdvertisingOperation::query()->when(! $actor->isSuperAdmin(), fn ($query) => $query->whereIn('customer_id', $actor->accessibleCustomerIds()));
    }

    private function nav(Request $request): array
    {
        return ['unreadAlerts' => $this->alertQuery($request)->whereNull('read_at')->count(), 'editor' => $this->editor];
    }
}
