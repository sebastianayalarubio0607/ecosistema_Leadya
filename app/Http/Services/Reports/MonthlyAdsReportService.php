<?php

namespace App\Http\Services\Reports;

use Illuminate\Support\Carbon;

/** Builds month-by-month views from the same account-scoped snapshots used by the daily reports. */
class MonthlyAdsReportService
{
    public function __construct(
        private readonly GoogleAdsPerformanceReportService $google,
        private readonly MetaAdsPerformanceReportService $meta,
    ) {}

    public static function reportKeys(string $platform, array $customerIds, int $year): array
    {
        $ids = array_values(array_unique(array_map('intval', $customerIds)));
        sort($ids);
        $fingerprint = hash('sha256', json_encode([$platform, $ids, $year], JSON_THROW_ON_ERROR));

        return [
            'result' => 'ads-monthly:'.$platform.':v1:'.$fingerprint,
            'status' => 'ads-monthly:'.$platform.':v1:status:'.$fingerprint,
        ];
    }

    public function build(string $platform, array $customerIds, int $year): array
    {
        abort_unless(in_array($platform, ['google', 'meta'], true), 404);
        abort_unless($year >= 2000 && $year <= now('America/Bogota')->year, 422, 'El año seleccionado no es válido.');

        $from = Carbon::create($year, 1, 1)->toDateString();
        $to = Carbon::create($year, 12, 31)->min(now('America/Bogota')->subDay())->toDateString();
        $current = $platform === 'google'
            ? $this->google->build($customerIds, $from, $to)
            : $this->meta->build($customerIds, $from, $to);
        $previous = $platform === 'google'
            ? $this->google->build($customerIds, Carbon::create($year - 1, 1, 1)->toDateString(), Carbon::create($year - 1, 12, 31)->min(Carbon::parse($to)->subYear())->toDateString())
            : null;

        return [
            'platform' => $platform,
            'year' => $year,
            'current' => $current,
            'previous' => $previous,
            'months' => $this->monthlySeries($current),
            'previous_months' => $previous ? $this->monthlySeries($previous) : [],
            'generated_at' => now()->toDateTimeString(),
        ];
    }

    private function monthlySeries(array $report): array
    {
        $result = [];
        foreach (($report['accounts'] ?? []) as $account) {
            $currency = (string) ($account['currency'] ?? 'N/D');
            $result[$currency] ??= [];
        }
        foreach (($report['days'] ?? []) as $currency => $rows) {
            foreach ($rows as $row) {
                $month = substr((string) ($row['date'] ?? ''), 0, 7);
                if ($month === '') continue;
                $result[$currency][$month] ??= ['month' => $month, 'conversions' => 0.0, 'spend' => 0.0, 'campaigns' => []];
                $result[$currency][$month]['conversions'] += (float) ($row['conversions'] ?? 0);
                $result[$currency][$month]['spend'] += (float) ($row['cost'] ?? $row['spend'] ?? 0);
            }
        }

        foreach (($report['campaign_days'] ?? []) as $currency => $campaignRows) {
            foreach ($campaignRows as $campaignId => $rows) {
                foreach ($rows as $row) {
                    $month = substr((string) ($row['date'] ?? ''), 0, 7);
                    if ($month === '') continue;
                    $result[$currency][$month]['campaigns'][$campaignId] ??= ['conversions' => 0.0, 'spend' => 0.0, 'types' => []];
                    $result[$currency][$month]['campaigns'][$campaignId]['conversions'] += (float) ($row['conversions'] ?? 0);
                    $result[$currency][$month]['campaigns'][$campaignId]['spend'] += (float) ($row['cost'] ?? $row['spend'] ?? 0);
                }
            }
        }

        foreach (($report['conversion_type_days'] ?? []) as $currency => $campaigns) {
            foreach ($campaigns as $campaignId => $types) {
                foreach ($types as $name => $dates) {
                    foreach ($dates as $date => $value) {
                        $month = substr((string) $date, 0, 7);
                        if ($month === '') continue;
                        $result[$currency][$month]['campaigns'][$campaignId] ??= ['conversions' => 0.0, 'spend' => 0.0, 'types' => []];
                        $result[$currency][$month]['campaigns'][$campaignId]['types'][$name] = ($result[$currency][$month]['campaigns'][$campaignId]['types'][$name] ?? 0) + (float) $value;
                    }
                }
            }
        }

        foreach ($result as &$months) {
            ksort($months);
            foreach ($months as &$month) ksort($month['campaigns']);
            unset($month);
        }
        unset($months);

        return $result;
    }
}
