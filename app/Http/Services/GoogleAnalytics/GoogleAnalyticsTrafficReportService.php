<?php

namespace App\Http\Services\GoogleAnalytics;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class GoogleAnalyticsTrafficReportService
{
    public function __construct(private readonly GoogleAnalyticsConnectionService $connectionService)
    {
    }

    /** Run five GA4 reports in one batch per property and combine the selected customer properties. */
    public function report(array $properties, string $startDate, string $endDate): array
    {
        // Cache only the aggregated result, never the access token or raw credentials.
        $propertyIds = collect($properties)
            ->map(fn ($property) => (string) $property->google_property_id)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $cacheKey = self::cacheKey($propertyIds, $startDate, $endDate);

        return Cache::remember($cacheKey, now()->addMinutes(60), function () use ($properties, $startDate, $endDate): array {
            return $this->buildReport($properties, $startDate, $endDate);
        });
    }

    /** Shared deterministic key lets queued work, the Livewire view, and PDF export reuse the same result. */
    public static function cacheKey(array $propertyIds, string $startDate, string $endDate): string
    {
        sort($propertyIds);

        return 'google-analytics:traffic:v2:'.hash('sha256', json_encode([
            'properties' => array_values(array_unique(array_map('strval', $propertyIds))),
            'start' => $startDate,
            'end' => $endDate,
        ], JSON_THROW_ON_ERROR));
    }

    /** Fetch and combine the report only after the equivalent cached result expires. */
    private function buildReport(array $properties, string $startDate, string $endDate): array
    {
        $start = \Illuminate\Support\Carbon::parse($startDate);
        $end = \Illuminate\Support\Carbon::parse($endDate);
        $duration = (int) $start->diffInDays($end) + 1;
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($duration - 1);
        $currentRange = ['startDate' => $startDate, 'endDate' => $endDate];
        $previousRange = ['startDate' => $previousStart->toDateString(), 'endDate' => $previousEnd->toDateString()];
        $token = $this->connectionService->accessToken();

        $channelUsers = [];
        $previousChannelUsers = [];
        $newChannelUsers = [];
        $daily = [];
        $cities = [];
        $pages = [];

        foreach ($properties as $property) {
            $id = (string) $property->google_property_id;
            $response = Http::withToken($token)->timeout(90)
                ->post('https://analyticsdata.googleapis.com/v1beta/properties/'.$id.':batchRunReports', [
                    'requests' => [
                        $this->request($currentRange, ['firstUserDefaultChannelGroup'], ['totalUsers', 'newUsers'], [['metric' => ['metricName' => 'totalUsers'], 'desc' => true]]),
                        $this->request($previousRange, ['firstUserDefaultChannelGroup'], ['totalUsers']),
                        $this->request($currentRange, ['date', 'firstUserDefaultChannelGroup'], ['totalUsers'], [
                            ['dimension' => ['dimensionName' => 'date']],
                            ['dimension' => ['dimensionName' => 'firstUserDefaultChannelGroup']],
                        ]),
                        $this->request($currentRange, ['city'], ['totalUsers'], [['metric' => ['metricName' => 'totalUsers'], 'desc' => true]]),
                        $this->request($currentRange, ['pageTitle', 'hostName', 'pagePath'], ['totalUsers'], [['metric' => ['metricName' => 'totalUsers'], 'desc' => true]], 100),
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('Google Analytics traffic report request failed.', [
                    'property_id' => $id,
                    'status' => $response->status(),
                    'google_error' => $response->json('error.message'),
                ]);
                throw new RuntimeException('No se pudo consultar la propiedad GA4 "'.$property->display_name.'". Revisa los permisos de la cuenta conectada.');
            }

            $reports = (array) $response->json('reports', []);
            if (count($reports) !== 5) {
                throw new RuntimeException('Google Analytics devolvió una respuesta incompleta para "'.$property->display_name.'".');
            }

            foreach (($reports[0]['rows'] ?? []) as $row) {
                $channel = (string) ($row['dimensionValues'][0]['value'] ?? '(not set)');
                $channelUsers[$channel] = ($channelUsers[$channel] ?? 0) + (int) ($row['metricValues'][0]['value'] ?? 0);
                $newChannelUsers[$channel] = ($newChannelUsers[$channel] ?? 0) + (int) ($row['metricValues'][1]['value'] ?? 0);
            }
            $this->sumDimensionRows($reports[1], $previousChannelUsers);
            foreach (($reports[2]['rows'] ?? []) as $row) {
                $date = $this->dateLabel($row['dimensionValues'][0]['value'] ?? '');
                $channel = (string) ($row['dimensionValues'][1]['value'] ?? '(not set)');
                $daily[$date][$channel] = ($daily[$date][$channel] ?? 0) + (int) ($row['metricValues'][0]['value'] ?? 0);
            }
            foreach (($reports[3]['rows'] ?? []) as $row) {
                $city = (string) ($row['dimensionValues'][0]['value'] ?? '(not set)');
                $cities[$city] = ($cities[$city] ?? 0) + (int) ($row['metricValues'][0]['value'] ?? 0);
            }
            foreach (($reports[4]['rows'] ?? []) as $row) {
                $dimensions = $row['dimensionValues'] ?? [];
                $title = (string) ($dimensions[0]['value'] ?? '(not set)');
                $host = (string) ($dimensions[1]['value'] ?? '');
                $path = (string) ($dimensions[2]['value'] ?? '/');
                $url = $host === '' ? $path : $host.$path;
                $key = mb_strtolower($title.'|'.$url);
                if (! isset($pages[$key])) {
                    $pages[$key] = ['title' => $title, 'url' => $url, 'users' => 0];
                }
                $pages[$key]['users'] += (int) ($row['metricValues'][0]['value'] ?? 0);
            }
        }

        $channels = [];
        foreach (array_unique(array_merge(array_keys($channelUsers), array_keys($previousChannelUsers))) as $channel) {
            $users = $channelUsers[$channel] ?? 0;
            $previous = $previousChannelUsers[$channel] ?? 0;
            $channels[] = [
                'name' => $channel,
                'users' => $users,
                'new_users' => $newChannelUsers[$channel] ?? 0,
                'previous_users' => $previous,
                'change_percent' => $previous > 0 ? (($users - $previous) / $previous) * 100 : null,
            ];
        }
        usort($channels, fn (array $a, array $b) => $b['users'] <=> $a['users']);

        $channelNames = array_column($channels, 'name');
        $days = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->format('Ymd');
            $days[] = [
                'key' => $key,
                'label' => $date->format('j M'),
                'channels' => array_map(fn (string $channel) => $daily[$key][$channel] ?? 0, $channelNames),
            ];
        }

        $cityRows = [];
        $cityTotal = array_sum($cities);
        arsort($cities);
        $topCities = array_slice($cities, 0, 9, true);
        foreach ($topCities as $city => $users) {
            $cityRows[] = ['name' => $city, 'users' => $users, 'percent' => $cityTotal > 0 ? ($users / $cityTotal) * 100 : 0];
        }
        $otherCityUsers = array_sum(array_slice($cities, 9, null, true));
        if ($otherCityUsers > 0) {
            $cityRows[] = ['name' => 'Otros', 'users' => $otherCityUsers, 'percent' => $cityTotal > 0 ? ($otherCityUsers / $cityTotal) * 100 : 0];
        }
        usort($pages, fn (array $a, array $b) => $b['users'] <=> $a['users']);

        return [
            'channels' => $channels,
            'days' => $days,
            'channel_names' => $channelNames,
            'property_names' => collect($properties)->pluck('display_name')->filter()->unique()->values()->all(),
            'cities' => $cityRows,
            'pages' => array_slice(array_values($pages), 0, 100),
            'totals' => [
                'users' => array_sum($channelUsers),
                'new_users' => array_sum($newChannelUsers),
                'city_users' => $cityTotal,
            ],
            'properties' => count($properties),
        ];
    }

    private function request(array $dateRange, array $dimensions, array $metrics, array $orderBys = [], int $limit = 10000): array
    {
        $request = [
            'dateRanges' => [$dateRange],
            'dimensions' => array_map(fn (string $name) => ['name' => $name], $dimensions),
            'metrics' => array_map(fn (string $name) => ['name' => $name], $metrics),
            'limit' => (string) $limit,
        ];
        if ($orderBys !== []) {
            $request['orderBys'] = $orderBys;
        }

        return $request;
    }

    private function sumDimensionRows(array $report, array &$totals): void
    {
        foreach (($report['rows'] ?? []) as $row) {
            $name = (string) ($row['dimensionValues'][0]['value'] ?? '(not set)');
            $totals[$name] = ($totals[$name] ?? 0) + (int) ($row['metricValues'][0]['value'] ?? 0);
        }
    }

    private function dateLabel(string $date): string
    {
        if (preg_match('/^\d{8}$/', $date)) {
            return substr($date, 0, 4).substr($date, 4, 2).substr($date, 6, 2);
        }

        return $date;
    }
}
