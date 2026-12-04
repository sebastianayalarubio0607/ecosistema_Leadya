<?php

namespace App\Http\Controllers\Advertising;

use App\Http\Controllers\Controller;
use App\Models\AdvertisingOperation;
use App\Services\Advertising\AdvertisingAccount;
use App\Services\Advertising\AdvertisingAccounts;
use App\Services\Advertising\AdvertisingApiException;
use App\Services\Advertising\AdvertisingFailure;
use App\Services\Advertising\AdvertisingOperations;
use App\Services\Advertising\CampaignCreationForm;
use App\Services\Advertising\MetaAdvertising;
use App\Services\Advertising\MetaComposerRecovery;
use App\Services\Advertising\MetaComposition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MetaComposerController extends Controller
{
    public function __construct(
        private AdvertisingAccounts $accounts,
        private AdvertisingOperations $operations,
        private MetaAdvertising $meta,
        private MetaComposition $composer,
        private CampaignCreationForm $campaignForm,
    ) {}

    public function show(Request $request): View
    {
        [$account, $resource, $context, $retryId, $retryStep] = $this->context($request);
        $query = $request->validate([
            'copy_id' => 'nullable|string|regex:/^\d{1,25}$/D',
            'parent_id' => 'nullable|string|regex:/^\d{1,25}$/D',
        ]);
        $retry = $retryId ? $this->retry($request, $account, $resource, $retryId, $retryStep) : null;
        $continuation = $retryStep ? $retry?->pendingTarget($retryStep) : null;
        $recovery = $retry?->command ?? [];
        if ($continuation) {
            $recovery = MetaComposerRecovery::pendingDraft($recovery, $retryStep, $continuation);
        }
        $draft = $recovery['draft'] ?? [];
        $legacy = $retry && $draft === [];
        $history = $retry?->before['configuracion_revisada'] ?? [];
        $previousError = $retry ? AdvertisingFailure::details($retry) : [];
        if ($continuation) {
            $history = array_values(array_filter($history, fn ($step) => ($step['step'] ?? null) === $retryStep || ($step['parent_step'] ?? null) === $retryStep));
            if (($previousError['step'] ?? null) === $retryStep) {
                $newStep = $resource === 'group' ? 'groups.0' : 'ads.0';
                $previousError['step'] = $newStep;
                $previousError['fields'] = array_map(fn ($field) => str_starts_with($field, $retryStep.'.') ? $newStep.substr($field, strlen($retryStep)) : $field, $previousError['fields'] ?? []);
            } else {
                $previousError = [];
            }
        }
        if ($retry?->action === 'duplicate') {
            $draft = $legacy ? MetaComposerRecovery::legacyCopy($history) : $draft;
            $query['copy_id'] = $draft['copy_id'] ?? null;
        } elseif ($retry) {
            $query['copy_id'] = null;
            $query['parent_id'] = $continuation['parent'] ?? $draft['parent'] ?? null;
        }
        $source = $campaignForm = $error = null;
        $lookup = $parents = [];
        try {
            if ($retry?->action === 'duplicate' && ! isset($query['copy_id'])) {
                $error = 'No se pudo identificar el recurso original de la copia en la bitácora.';
            } elseif (isset($query['copy_id'])) {
                abort_if($this->accounts->hasOtherMetaAccountCustomers($account), 422, 'La copia requiere una cuenta exclusiva del cliente.');
                $source = $this->meta->find($account, $resource, $query['copy_id']);
            } else {
                $lookup = $this->composer->lookups($account);
                $campaignForm = $resource === 'campaign' ? $this->campaignForm->viewData($account) : null;
                if ($resource !== 'campaign') {
                    $parentResource = $resource === 'group' ? 'campaign' : 'group';
                    $rows = $this->parentRows($account, $parentResource, $query['parent_id'] ?? null, (bool) $retry);
                    $parents = collect($rows)->reject(fn ($row) => in_array($row['status'], ['DELETED', 'ARCHIVED'], true))
                        ->map(fn ($row) => [
                            'id' => $row['id'], 'name' => $row['name'],
                            'budget' => (int) ($row['data']['daily_budget'] ?? 0) > 0 || (int) ($row['data']['lifetime_budget'] ?? 0) > 0,
                            'objective' => $row['data']['objective'] ?? null, 'destination' => $row['data']['destination_type'] ?? null,
                            'page' => (string) data_get($row, 'data.promoted_object.page_id', ''),
                        ])->values()->all();
                }
            }
        } catch (AdvertisingApiException $exception) {
            $error = $exception->getMessage();
        }
        if ($legacy && $retry->action === 'compose' && $error === null) {
            $draft = MetaComposerRecovery::legacyDraft($history, $lookup, $campaignForm, $parents);
            if ($continuation) {
                $draft['parent'] = $continuation['parent'];
            }
        }
        if ($retry && $resource === 'campaign' && $retry->action === 'compose' && $error === null) {
            $draft = MetaComposerRecovery::restoreConversionDefaults($draft, $history, $lookup);
            if (MetaComposerRecovery::requiresSpecialCategory($draft, $history)) {
                $error = 'Este envío tenía una categoría especial. Usa Meta Ads Manager para conservarla.';
            }
        }
        $resourceId = $source['id'] ?? null;
        $parentId = $draft['parent'] ?? $query['parent_id'] ?? '';
        if ($retry && ! in_array($parentId, array_column($parents, 'id'), true)) {
            $parentId = '';
            if ($continuation && $error === null) {
                $error = 'El recurso padre confirmado ya no está disponible en esta cuenta.';
            }
        }
        $returnContext = $context + array_filter(['parent_id' => $parentId]);
        $reviewContext = $context + array_filter(['retry_id' => $retryId, 'retry_step' => $retryStep]);
        $uploads = $recovery['uploads'] ?? [];
        $reviewOnOpen = $retry && $error === null && ($source || isset($lookup['currency'])) && $request->boolean('review_retry');

        return view('advertising.meta-composer', compact('account', 'resource', 'context', 'returnContext', 'source', 'resourceId', 'parentId', 'lookup', 'campaignForm', 'parents', 'error', 'retry', 'reviewContext', 'previousError', 'draft', 'uploads', 'legacy', 'continuation', 'reviewOnOpen'));
    }

    public function review(Request $request): JsonResponse
    {
        [$account, $resource, , $retryId, $retryStep] = $this->context($request);
        $retry = $retryId ? $this->retry($request, $account, $resource, $retryId, $retryStep) : null;
        if ($retry?->action === 'compose' && $resource === 'campaign'
            && MetaComposerRecovery::requiresSpecialCategory($retry->command['draft'] ?? [], $retry->before['configuracion_revisada'] ?? [])) {
            throw ValidationException::withMessages(['campaign.categories' => 'Este envío tenía una categoría especial. Usa Meta Ads Manager para conservarla.']);
        }
        $data = $request->validate(['draft' => 'required|json|max:280000']);
        $input = json_decode($data['draft'], true, 64, JSON_BIGINT_AS_STRING);
        if (! is_array($input) || array_is_list($input)) {
            throw ValidationException::withMessages(['draft' => 'No se pudo leer el formulario.']);
        }
        $media = $this->media($request);
        $duplicate = isset($input['copy_id']);
        $action = $duplicate ? 'duplicate' : 'compose';
        abort_if($retry && $retry->action !== $action, 422, 'El formulario debe conservar el tipo de operación original.');
        if ($retryStep) {
            $target = $retry->pendingTarget($retryStep);
            $collection = $resource === 'group' ? 'groups' : 'ads';
            abort_unless(($input['parent'] ?? null) === $target['parent'] && is_array($input[$collection] ?? null) && count($input[$collection]) === 1,
                422, 'El reintento debe conservar el recurso pendiente y su destino confirmado.');
            if ($resource === 'group' && collect($retry->before['configuracion_revisada'] ?? [])->contains(fn ($step) => ($step['parent_step'] ?? null) === $retryStep)
                && empty($input['groups'][0]['ads'])) {
                throw ValidationException::withMessages(['groups.0.ads' => 'Agrega al menos un anuncio para completar el conjunto pendiente.']);
            }
        }
        if ($retry && $duplicate) {
            $copyId = $retry->command['draft']['copy_id'] ?? MetaComposerRecovery::legacyCopy($retry->before['configuracion_revisada'] ?? [])['copy_id'] ?? null;
            abort_unless($copyId === $input['copy_id'], 422, 'La copia debe conservar el recurso de origen.');
        }
        try {
            if ($duplicate) {
                $copy = Validator::make($input, [
                    'copy_id' => 'required|string|regex:/^\d{1,25}$/D', 'children' => 'required|boolean',
                    'suffix' => 'required|string|max:30',
                ])->validate();
                if (! filled(trim($copy['suffix']))) {
                    throw ValidationException::withMessages(['suffix' => 'Escribe un sufijo para distinguir los recursos duplicados.']);
                }
                $plan = $this->composer->copyPlan($request->user(), $account, $resource, $copy['copy_id'], (bool) $copy['children'], ' '.trim($copy['suffix']));
            } else {
                $plan = $this->composer->plan($request->user(), $account, $resource, $input, $media);
                $this->composer->validateForReview($request->user(), $account, $plan);
            }
        } catch (AdvertisingApiException $exception) {
            $diagnostic = Arr::only($exception->diagnostic, ['code', 'subcode', 'step', 'fields']);
            Log::warning('Meta rechazó la revisión publicitaria', [
                'account' => $account->id, 'customer_id' => $account->customer->id,
                'provider_request_id' => $exception->requestId,
            ] + $diagnostic);
            return response()->json([
                'errors' => ['meta' => [$exception->diagnostic['user_message'] ?? $exception->diagnostic['technical_message'] ?? $exception->getMessage()]],
                'diagnostic' => $diagnostic + ['reference' => $exception->requestId],
            ], 422);
        }
        $id = (string) Str::uuid();
        $summary = $this->composer->summary($plan);
        $cached = Cache::put('meta-composer-review:'.$id, Crypt::encrypt([
            'identity' => $this->identity($request, $account, $resource, $retryId, $retryStep),
            'action' => $action,
            'plan' => $plan,
            'summary' => $summary,
            'draft' => $duplicate ? $copy : Arr::only($input, ['campaign', 'parent', 'groups', 'ads']),
        ]), now()->addMinutes(20));
        abort_unless($cached, 503, 'No se pudo guardar la revisión. Inténtalo nuevamente.');

        return response()->json(['id' => $id, 'summary' => $summary]);
    }

    public function confirm(Request $request): JsonResponse
    {
        [$account, $resource, $context, $retryId, $retryStep] = $this->context($request);
        $data = $request->validate(['review_id' => 'required|uuid', 'parent_id' => 'nullable|string|regex:/^\d{1,25}$/D']);
        $stored = Cache::get('meta-composer-review:'.$data['review_id']);
        abort_if(! $stored, 409, 'La revisión venció. Abre el resumen nuevamente.');
        $review = Crypt::decrypt($stored);
        abort_unless($review['identity'] === $this->identity($request, $account, $resource, $retryId, $retryStep), 403);
        DB::transaction(function () use ($request, $account, $resource, $retryId, $retryStep, $review, $data): void {
            $retry = $retryId ? $this->retry($request, $account, $resource, $retryId, $retryStep, $data['review_id']) : null;
            if ($retry && $this->queuedRetry($retry, $retryStep) === $data['review_id']) {
                return;
            }
            $this->operations->enqueue($request->user(), $account, $resource, $review['action'], null, $data['review_id'], [
                'plan' => $review['plan'], 'summary' => $review['summary'], 'draft' => $review['draft'] ?? null, 'retry_of' => $retry?->id,
                'retry_of_step' => $retryStep,
                'log_id' => $retry ? ($retry->log_id ?? $retry->id) : null,
            ]);
            if ($retry) {
                $after = $retry->after ?? [];
                if ($retryStep === null) {
                    $after['retry_id'] = $data['review_id'];
                    $retry->command = null;
                } else {
                    $after['step_retries'][$retryStep] = $data['review_id'];
                }
                $retry->after = $after;
                $retry->saveQuietly();
                if ($retry->log_id !== null) {
                    AdvertisingOperation::whereKey($retry->log_id)->update(['updated_at' => now()]);
                }
            }
        });
        $request->session()->flash('status', 'Operación en cola. Consulta el resultado y los recursos creados en la bitácora.');

        return response()->json(['url' => route('advertising.index', $context + array_filter(['parent_id' => $data['parent_id'] ?? null]))]);
    }

    private function media(Request $request): array
    {
        $media = [];
        $bytes = 0;
        foreach (Arr::dot($request->file('files', [])) as $path => $file) {
            $field = preg_match('/^(?:groups\.[0-7]\.ads\.|ads\.)\d{1,2}$/D', $path) ? $path.'.files' : 'files';
            if ($field === 'files' || ! $file instanceof UploadedFile
                || ! $file->isValid() || ! in_array($file->getMimeType(), ['image/jpeg', 'image/png'], true)) {
                throw ValidationException::withMessages([$field => 'Selecciona una imagen JPG o PNG válida.']);
            }
            $bytes += $file->getSize();
            if ($bytes > 2 * 1024 * 1024) {
                throw ValidationException::withMessages([$field => 'Reduce el peso de las imágenes adjuntas a un máximo de 2 MB en total o elige imágenes de la biblioteca.']);
            }
            data_set($media, $path, ['name' => Str::limit($file->getClientOriginalName(), 120), 'bytes' => base64_encode($file->get())]);
        }

        return $media;
    }

    private function context(Request $request): array
    {
        $actor = $request->user();
        foreach (['ver', 'crear', 'publicar'] as $permission) {
            abort_unless($actor->hasPermission('leadsya.gestion_publicitaria.'.$permission), 403);
        }
        $data = $request->validate([
            'customer_id' => 'required|integer|min:1',
            'connection' => 'required|string|regex:/^meta:\d{1,25}$/D',
            'resource' => 'required|in:campaign,group,ad',
            'page' => 'nullable|string|regex:/^\d{1,25}$/D',
            'retry_id' => 'required_with:retry_step|nullable|uuid',
            'retry_step' => ['nullable', 'string', 'regex:/^(?:groups\.\d+(?:\.ads\.\d+)?|ads\.\d+)$/D'],
        ]);
        $account = $this->accounts->resolve($actor, (int) $data['customer_id'], 'meta', substr($data['connection'], 5), $data['page'] ?? null);
        $this->accounts->authorizeWrite($actor, $account);

        return [$account, $data['resource'], array_filter(Arr::except($data, ['retry_id', 'retry_step'])), $data['retry_id'] ?? null, $data['retry_step'] ?? null];
    }

    private function identity(Request $request, AdvertisingAccount $account, string $resource, ?string $retryId, ?string $retryStep): array
    {
        $identity = [$request->user()->id, (int) $request->user()->session_version, $request->session()->getId(), $account->customer->id, $account->id, $account->page?->meta_page_id, $resource];
        if ($retryId !== null) {
            $identity[] = $retryId;
        }
        if ($retryStep !== null) {
            $identity[] = $retryStep;
        }

        return $identity;
    }

    private function retry(Request $request, AdvertisingAccount $account, string $resource, string $id, ?string $step, ?string $reviewId = null): AdvertisingOperation
    {
        $operation = AdvertisingOperation::query()->where('customer_id', $account->customer->id)
            ->where('platform', 'meta')->where('account', $account->id)
            ->where('page_id', $account->page?->meta_page_id)
            ->when($reviewId !== null, fn ($query) => $query->lockForUpdate())->findOrFail($id);
        $actor = $request->user();
        abort_unless((int) $operation->actor_user_id === (int) $actor->id || $actor->hasPermission('leadsya.gestion_publicitaria.auditoria'), 403);
        $targetResource = $step === null ? $operation->resource : ($operation->pendingTarget($step)['resource'] ?? null);
        abort_unless($targetResource === $resource, 409, 'Este recurso no está disponible para reintento.');
        $alreadyQueued = $reviewId !== null && $this->queuedRetry($operation, $step) === $reviewId;
        abort_unless($alreadyQueued || $operation->canCorrect($actor, $step), 409, 'Este intento ya fue reenviado o su resultado requiere consultar los recursos confirmados.');

        return $operation;
    }

    private function queuedRetry(AdvertisingOperation $operation, ?string $step): ?string
    {
        return $step === null ? ($operation->after['retry_id'] ?? null) : ($operation->after['step_retries'][$step] ?? null);
    }

    private function parentRows(AdvertisingAccount $account, string $resource, ?string $id, bool $retry): array
    {
        if ($id !== null) {
            try {
                $row = $this->meta->find($account, $resource, $id);
                if (! $retry || ! in_array($row['status'], ['DELETED', 'ARCHIVED'], true)) {
                    return [$row];
                }
            } catch (NotFoundHttpException $exception) {
                if (! $retry) {
                    throw $exception;
                }
            }
        }

        return $this->meta->listing($account, $resource, null)['rows'];
    }
}
