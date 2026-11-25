<?php

namespace App\Http\Controllers\Advertising;

use App\Http\Controllers\Controller;
use App\Models\AdvertisingOperation;
use App\Services\Advertising\AdvertisingAccount;
use App\Services\Advertising\AdvertisingAccounts;
use App\Services\Advertising\AdvertisingApiException;
use App\Services\Advertising\AdvertisingEditor;
use App\Services\Advertising\AdvertisingOperations;
use App\Services\Advertising\CampaignCreationForm;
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
            $recent = $this->visibleOperations($request)->where('actor_user_id', $request->user()->id)
                ->where('customer_id', $account->customer->id)->where('account', $account->id)->where('platform', $account->platform)
                ->latest()->limit(6)->get();
        }

        return view('advertising.index', compact('customers', 'customer', 'accounts', 'account', 'resources', 'pages', 'context', 'listing', 'error', 'recent') + $this->nav($request));
    }

    public function create(Request $request): View
    {
        return $this->form($request, null);
    }

    public function show(Request $request, string $id): View|RedirectResponse
    {
        [$account, $resource, $context] = $this->context($request);
        try {
            $row = $this->operations->provider($account->platform)->find($account, $resource, $id);
        } catch (AdvertisingApiException $exception) {
            return redirect()->route('advertising.index', $context)->withErrors(['provider' => $exception->getMessage()]);
        }
        $row['data'] = $this->operations->redact($row['data']);
        $title = $this->editor->resources($account->platform)[$resource];

        return view('advertising.show', compact('account', 'resource', 'context', 'row', 'title') + $this->nav($request));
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
        $records = $this->visibleOperations($request)->when($customer, fn ($query) => $query->where('customer_id', $customer))->latest()->paginate(30)->withQueryString();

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
        $row = $creating ? null : $provider->find($account, $resource, $id);
        $snapshot = $row ? $this->operations->snapshot($row['data']) : null;
        if ($row) {
            $row['data'] = $this->operations->redact($row['data']);
        }
        $campaignForm = $creating && $resource === 'campaign' ? $this->campaignForm->viewData($account) : null;
        $fields = $campaignForm === null ? $this->editor->fields($account->platform, $resource, $creating) : [];
        $advancedFields = $campaignForm === null ? $provider->advancedFields($resource, $creating) : [];
        $resources = $this->editor->resources($account->platform);
        $parentField = match ($this->editor->parentKind($resource)) {
            'campaign' => $account->platform === 'meta' ? 'campaign_id' : 'campaign',
            'group' => $account->platform === 'meta' ? 'adset_id' : 'adGroup',
            'asset-group' => 'assetGroup',
            default => null,
        };

        return view('advertising.edit', compact('account', 'resource', 'context', 'creating', 'row', 'snapshot', 'fields', 'advancedFields', 'resources', 'parentField', 'campaignForm') + $this->nav($request));
    }

    private function submit(Request $request, string $action, ?string $id = null): RedirectResponse
    {
        [$account, $resource, $context] = $this->context($request);
        abort_if($id !== null && ! preg_match('/^[0-9A-Z_~]{1,120}$/D', $id), 404);
        $creatingCampaign = $resource === 'campaign' && $action === 'create';
        $data = $request->validate([
            'operation_id' => 'required|uuid',
            'snapshot' => $action === 'update' ? 'required|string|size:64' : 'prohibited',
            'advanced' => $creatingCampaign ? 'prohibited' : 'nullable|string|max:950000',
            'values' => $creatingCampaign ? 'prohibited' : 'nullable|array|max:30',
            'campaign' => $creatingCampaign ? 'required|array|max:40' : 'prohibited',
            'campaign_currency_signature' => $creatingCampaign ? 'required|string|size:64' : 'prohibited',
            'media' => $action === 'create' && in_array($resource, ['image', 'asset'], true) ? 'nullable|file|mimes:jpg,jpeg,png,gif|image|max:4096' : 'prohibited',
            'confirm' => $action === 'remove' ? 'accepted' : 'nullable',
        ]);
        $command = array_intersect_key($data, array_flip(['advanced', 'values', 'snapshot', 'campaign']));
        if ($creatingCampaign) {
            $payload = $this->campaignForm->payload($account, $command['campaign'], currencySignature: $data['campaign_currency_signature']);
            $command['campaign_currency'] = $payload['currency'];
            if ($account->platform === 'meta' && isset($payload['native']['promoted_object']['page_id'])) {
                $account = $this->accounts->resolve($request->user(), $account->customer->id, $account->platform, $account->id, $payload['native']['promoted_object']['page_id']);
            }
        } else {
            $this->editor->payload($account->platform, $resource, $action === 'create', $command['advanced'] ?? null, $command['values'] ?? []);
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
