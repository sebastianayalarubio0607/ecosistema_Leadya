<?php

namespace App\Jobs;

use App\Http\Services\GoogleAnalytics\GoogleAnalyticsTrafficReportService;
use App\Models\GoogleAnalyticsProperty;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/** Preloads a filtered GA4 report away from the Livewire request on the reports queue. */
class GenerateTrafficPageReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;
    public array $backoff = [15, 60, 180];

    public function __construct(
        public array $propertyIds,
        public string $dateFrom,
        public string $dateTo,
        public string $statusCacheKey,
    ) {
        $this->onConnection('reportes')->onQueue('reportes');
    }

    public function handle(GoogleAnalyticsTrafficReportService $service): void
    {
        Cache::put($this->statusCacheKey, ['state' => 'processing'], now()->addMinutes(20));

        $properties = GoogleAnalyticsProperty::query()
            ->whereIn('id', $this->propertyIds)
            ->orderBy('google_property_id')
            ->get();

        if ($properties->count() !== count(array_unique($this->propertyIds))) {
            throw new RuntimeException('Una propiedad seleccionada dejó de estar disponible.');
        }

        $service->report($properties->all(), $this->dateFrom, $this->dateTo);

        Cache::put($this->statusCacheKey, ['state' => 'ready'], now()->addMinutes(60));
    }

    public function failed(Throwable $exception): void
    {
        // Keep provider details out of the browser; Laravel logs the exception through the queue worker.
        Cache::put($this->statusCacheKey, [
            'state' => 'failed',
            'message' => 'No se pudo consultar el reporte. Verifica la conexión de Analytics e inténtalo de nuevo.',
        ], now()->addMinutes(60));
    }
}
