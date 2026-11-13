<?php

namespace App\Jobs;

use App\Http\Services\Reports\BudgetInvestmentReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class BuildBudgetInvestmentReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(
        public array $customerIds,
        public string $dateFrom,
        public string $dateTo,
        public bool $convert,
        public string $resultKey,
        public string $statusKey,
    ) {
        $this->onConnection('reportes')->onQueue('reportes');
    }

    public function handle(BudgetInvestmentReportService $service): void
    {
        Cache::put($this->statusKey, ['state' => 'processing', 'processing_at' => now()->timestamp], now()->addMinutes(30));
        try {
            $report = $service->build($this->customerIds, $this->dateFrom, $this->dateTo, $this->convert);
            Cache::put($this->resultKey, $report, now()->addHour());
            Cache::put($this->statusKey, ['state' => 'ready'], now()->addHour());
        } catch (Throwable $exception) {
            Log::error('Budget and investment report query failed.', [
                'customer_ids' => $this->customerIds,
                'date_from' => $this->dateFrom,
                'date_to' => $this->dateTo,
                'error' => $exception->getMessage(),
            ]);
            Cache::put($this->statusKey, ['state' => 'failed'], now()->addMinutes(30));
            throw $exception;
        }
    }
}
