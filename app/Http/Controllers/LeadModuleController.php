<?php

namespace App\Http\Controllers;

use App\Http\Requests\GeneralLeadsDashboardFilterRequest;
use App\Http\Services\GeneralLeads\GeneralLeadsDashboardService;
use App\Http\Services\GeneralLeads\GeneralLeadsFilters;
use App\Jobs\ReprocessLeadIntegrationJob;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\LeadIntegration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LeadModuleController extends Controller
{
    private const VIEW_PERMISSION = 'leadsya.leads_module.ver';
    private const REPROCESS_PERMISSION = 'leadsya.leads_module.reprocesar_integracion';
    private const BATCH_PERMISSION = 'leadsya.leads_module.procesar_lote';

    public function index(GeneralLeadsDashboardFilterRequest $request): View
    {
        abort_unless($request->user()?->hasPermission(self::VIEW_PERMISSION), 403);

        return view('leads.index');
    }

    public function period(GeneralLeadsDashboardFilterRequest $request, GeneralLeadsDashboardService $service): View
    {
        abort_unless($request->user()?->hasPermission(self::VIEW_PERMISSION), 403);

        $filters = GeneralLeadsFilters::fromRequest($request);

        return view('dashboard.general-leads.list', [
            'dashboard' => $service->list($request, $filters),
            'leadModule' => true,
        ]);
    }

    public function batchIndex(Request $request): View
    {
        abort_unless($request->user()?->hasPermission(self::BATCH_PERMISSION), 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $this->validateDateRange($filters['from'] ?? null, $filters['to'] ?? null);

        $customers = Customer::query()->orderBy('name')->get(['id', 'name']);
        $selectedCustomerId = $request->integer('customer_id') ?: null;
        $selectedCustomer = $selectedCustomerId
            ? $customers->firstWhere('id', $selectedCustomerId)
            : null;

        if ($selectedCustomerId && ! $selectedCustomer) {
            abort(404);
        }

        $integrations = $selectedCustomer
            ? Integration::query()
                ->where('customer_id', $selectedCustomer->id)
                ->where('status', true)
                ->orderByDesc('priority')
                ->orderBy('name')
                ->get(['id', 'customer_id', 'name', 'integrationtype_id'])
            : collect();

        $requestedIntegrationId = $request->integer('integration_id') ?: null;
        $selectedIntegration = $requestedIntegrationId
            ? $integrations->firstWhere('id', $requestedIntegrationId)
            : null;

        if ($requestedIntegrationId && ! $selectedIntegration) {
            abort(404);
        }

        $leads = $selectedIntegration
            ? Lead::query()
                ->select(['id', 'customer_id', 'name', 'last_name', 'email', 'created_at'])
                ->where('customer_id', $selectedCustomer->id)
                ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfMinute()))
                ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfMinute()))
                ->with(['leadIntegrations' => fn ($query) => $query
                    ->where('integration_id', $selectedIntegration->id)
                    ->select(['id', 'lead_id', 'integration_id', 'status', 'answer', 'answer_code', 'updated_at'])
                    ->orderByDesc('id')])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(100)
                ->withQueryString()
            : null;

        $batchName = $selectedIntegration
            ? $this->batchName($selectedCustomer->id, $selectedIntegration->id)
            : null;
        $activeBatch = $batchName
            ? DB::table(config('queue.batching.table', 'job_batches'))
                ->where('name', $batchName)
                ->whereNull('finished_at')
                ->whereNull('cancelled_at')
                ->orderByDesc('created_at')
                ->first()
            : null;

        return view('leads.batch', compact(
            'customers',
            'selectedCustomer',
            'integrations',
            'selectedIntegration',
            'leads',
            'filters',
            'activeBatch'
        ));
    }

    public function batchStatus(Request $request, string $batchId)
    {
        abort_unless($request->user()?->hasPermission(self::BATCH_PERMISSION), 403);

        $batch = Bus::findBatch($batchId);
        abort_unless($batch && str_starts_with($batch->name, 'leads-module:customer:'), 404);

        return response()->json([
            'id' => $batch->id,
            'total' => $batch->totalJobs,
            'pending' => $batch->pendingJobs,
            'failed' => $batch->failedJobs,
            'processed' => max(0, $batch->totalJobs - $batch->pendingJobs),
            'progress' => $batch->progress(),
            'finished' => $batch->finished(),
            'cancelled' => $batch->cancelled(),
        ]);
    }

    public function batchReprocess(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasPermission(self::BATCH_PERMISSION), 403);

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'integration_id' => ['required', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'lead_ids' => ['required', 'array', 'min:1', 'max:100'],
            'lead_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $this->validateDateRange($validated['from'] ?? null, $validated['to'] ?? null);

        $customer = Customer::query()->findOrFail($validated['customer_id']);
        $integration = Integration::query()
            ->whereKey($validated['integration_id'])
            ->where('customer_id', $customer->id)
            ->where('status', true)
            ->firstOrFail();
        $leadIds = array_map('intval', $validated['lead_ids']);
        $eligibleLeadIds = Lead::query()
            ->where('customer_id', $customer->id)
            ->when($validated['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfMinute()))
            ->when($validated['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfMinute()))
            ->whereIn('id', $leadIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($eligibleLeadIds) !== count($leadIds)) {
            throw ValidationException::withMessages([
                'lead_ids' => 'Algunos leads no pertenecen al cliente seleccionado o ya no están disponibles.',
            ]);
        }

        $batch = DB::transaction(function () use ($eligibleLeadIds, $customer, $integration, $user) {
            $lockedIntegration = Integration::query()
                ->whereKey($integration->id)
                ->lockForUpdate()
                ->firstOrFail();
            $batchName = $this->batchName($customer->id, $lockedIntegration->id);
            $activeBatch = DB::table(config('queue.batching.table', 'job_batches'))
                ->where('name', $batchName)
                ->whereNull('finished_at')
                ->whereNull('cancelled_at')
                ->lockForUpdate()
                ->exists();

            if ($activeBatch) {
                throw ValidationException::withMessages([
                    'lead_ids' => 'Ya hay un lote procesándose para esta integración. Espera a que termine antes de iniciar otro.',
                ]);
            }

            $jobs = [];
            $skipped = 0;

            foreach ($eligibleLeadIds as $leadId) {
                $leadIntegrationId = DB::transaction(function () use ($leadId, $customer, $lockedIntegration, $user): ?int {
                    $lead = Lead::query()
                        ->where('customer_id', $customer->id)
                        ->lockForUpdate()
                        ->find($leadId);

                    if (! $lead) {
                        return null;
                    }

                    $pendingDelivery = LeadIntegration::query()
                        ->where('lead_id', $lead->id)
                        ->where('integration_id', $lockedIntegration->id)
                        ->where('status', 'pending')
                        ->lockForUpdate()
                        ->first();

                    if ($pendingDelivery) {
                        return null;
                    }

                    $delivery = LeadIntegration::query()
                        ->where('lead_id', $lead->id)
                        ->where('integration_id', $lockedIntegration->id)
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();

                    $isReprocessing = (bool) $delivery;
                    $delivery ??= new LeadIntegration([
                        'lead_id' => $lead->id,
                        'integration_id' => $lockedIntegration->id,
                    ]);

                    $delivery->forceFill([
                        'status' => 'pending',
                        'is_reprocessed' => $isReprocessing,
                        'reprocess_count' => ((int) $delivery->reprocess_count) + ($isReprocessing ? 1 : 0),
                        'last_reprocessed_at' => $isReprocessing ? now() : null,
                        'reprocessed_by' => $isReprocessing ? $user->id : null,
                    ])->save();

                    return (int) $delivery->id;
                });

                if (! $leadIntegrationId) {
                    $skipped++;
                    continue;
                }

                $jobs[] = new ReprocessLeadIntegrationJob($leadIntegrationId);
            }

            if ($jobs === []) {
                return ['batch' => null, 'queued' => 0, 'skipped' => $skipped];
            }

            $batch = Bus::batch($jobs)
                ->name($batchName)
                ->allowFailures()
                ->onQueue('default')
                ->dispatch();

            return ['batch' => $batch, 'queued' => count($jobs), 'skipped' => $skipped];
        });

        $queued = $batch['queued'];
        $skipped = $batch['skipped'];

        if ($queued === 0 && $skipped > 0) {
            Log::info('No se encoló ningún lead seleccionado porque ya estaba en proceso.', [
                'customer_id' => $customer->id,
                'integration_id' => $integration->id,
                'actor_user_id' => $user->id,
            ]);
        }

        return redirect()->route('leads-module.batch.index', [
            'customer_id' => $customer->id,
            'integration_id' => $integration->id,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ])->with('status', "Se pusieron {$queued} leads en cola".($skipped ? "; {$skipped} se omitieron o ya estaban en proceso." : '.'));
    }

    private function batchName(int $customerId, int $integrationId): string
    {
        return "leads-module:customer:{$customerId}:integration:{$integrationId}";
    }

    private function validateDateRange(?string $from, ?string $to): void
    {
        if ($from && $to && Carbon::parse($to)->lt(Carbon::parse($from))) {
            throw ValidationException::withMessages([
                'to' => 'La fecha y hora final no puede ser anterior a la inicial.',
            ]);
        }
    }

    public function reprocess(GeneralLeadsDashboardFilterRequest $request, int $leadIntegration): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasPermission(self::REPROCESS_PERMISSION), 403);

        $leadIntegrationId = DB::transaction(function () use ($leadIntegration, $user): int {
            $delivery = LeadIntegration::query()
                ->with('lead:id,customer_id')
                ->lockForUpdate()
                ->findOrFail($leadIntegration);

            abort_unless($delivery->status !== 'pending', 409, 'Esta integración ya tiene un envío pendiente. Espera a que termine antes de reenviar el lead.');
            abort_unless($delivery->lead, 404);

            $integration = Integration::query()
                ->whereKey($delivery->integration_id)
                ->where('customer_id', $delivery->lead->customer_id)
                ->firstOrFail();

            abort_unless($integration->status, 409, 'La integración está inactiva. Actívala antes de reenviar el lead.');

            $delivery->forceFill([
                'status' => 'pending',
                'is_reprocessed' => true,
                'reprocess_count' => ((int) $delivery->reprocess_count) + 1,
                'last_reprocessed_at' => now(),
                'reprocessed_by' => $user->id,
            ])->save();

            return (int) $delivery->id;
        });

        try {
            ReprocessLeadIntegrationJob::dispatch($leadIntegrationId)->afterCommit();
        } catch (\Throwable $exception) {
            LeadIntegration::query()
                ->whereKey($leadIntegrationId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'failed',
                    'answer' => mb_substr('No fue posible poner el reproceso en cola: '.$exception->getMessage(), 0, 60000),
                    'answer_code' => 500,
                    'updated_at' => now(),
                ]);

            Log::error('No se pudo despachar el reproceso de una integración de lead.', [
                'lead_integration_id' => $leadIntegrationId,
                'actor_user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->back()->withErrors(['reprocess' => 'No fue posible programar el reproceso. El envío continúa marcado como fallido.']);
        }

        Log::info('Reproceso manual de integración de lead solicitado.', [
            'lead_integration_id' => $leadIntegrationId,
            'actor_user_id' => $user->id,
        ]);

        return redirect()->back()->with('status', 'El lead quedó en cola para reprocesarse en esa integración.');
    }
}
