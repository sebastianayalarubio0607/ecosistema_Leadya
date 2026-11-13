<?php

namespace App\Jobs;

use App\Http\Services\Integration\IntegrationService;
use App\Models\LeadIntegration;
use Illuminate\Bus\Queueable;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class ReprocessLeadIntegrationJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $leadIntegrationId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping("lead-integration:{$this->leadIntegrationId}"))->expireAfter(600)];
    }

    public function handle(IntegrationService $integrationService): void
    {
        $integrationService->processExistingLeadIntegration($this->leadIntegrationId);
    }

    public function failed(?\Throwable $exception): void
    {
        LeadIntegration::query()
            ->whereKey($this->leadIntegrationId)
            ->where('status', 'pending')
            ->update([
                'status' => 'failed',
                'answer' => mb_substr($exception?->getMessage() ?: 'Error inesperado al reprocesar la integración.', 0, 60000),
                'answer_code' => 500,
                'updated_at' => now(),
            ]);
    }
}
