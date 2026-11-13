<?php

namespace App\Jobs;

use App\Http\Services\Reports\MonthlyAdsReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class BuildMonthlyAdsReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(public string $platform, public array $customerIds, public int $year, public string $resultKey, public string $statusKey)
    {
        $this->onConnection('reportes')->onQueue('reportes');
    }

    public function handle(MonthlyAdsReportService $service): void
    {
        Cache::put($this->statusKey, ['state' => 'processing', 'processing_at' => now()->timestamp], now()->addMinutes(30));
        try {
            Cache::put($this->resultKey, $service->build($this->platform, $this->customerIds, $this->year), now()->addHour());
            Cache::put($this->statusKey, ['state' => 'ready'], now()->addHour());
        } catch (Throwable $exception) {
            Log::error('Monthly Ads report job failed.', ['platform' => $this->platform, 'customer_ids' => $this->customerIds, 'year' => $this->year, 'error' => $exception->getMessage()]);
            Cache::put($this->statusKey, ['state' => 'failed', 'message' => $exception->getMessage()], now()->addMinutes(30));
            throw $exception;
        }
    }
}
