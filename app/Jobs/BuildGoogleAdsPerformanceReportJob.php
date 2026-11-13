<?php

namespace App\Jobs;

use App\Http\Services\Reports\GoogleAdsPerformanceReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class BuildGoogleAdsPerformanceReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;

    public function __construct(public array $customerIds, public string $from, public string $to, public string $resultKey, public string $statusKey)
    {
        $this->onConnection('reportes')->onQueue('reportes');
    }

    public function handle(GoogleAdsPerformanceReportService $service): void
    {
        Cache::put($this->statusKey, ['state' => 'processing', 'processing_at' => now()->timestamp], now()->addMinutes(30));
        try {
            Cache::put($this->resultKey, $service->build($this->customerIds, $this->from, $this->to), now()->addHour());
            Cache::put($this->statusKey, ['state' => 'ready'], now()->addHour());
        } catch (Throwable $exception) {
            Log::error('Google Ads performance report job failed.', ['customer_ids' => $this->customerIds, 'from' => $this->from, 'to' => $this->to, 'error' => $exception->getMessage()]);
            Cache::put($this->statusKey, ['state' => 'failed', 'message' => $exception->getMessage()], now()->addMinutes(30));
            throw $exception;
        }
    }
}
