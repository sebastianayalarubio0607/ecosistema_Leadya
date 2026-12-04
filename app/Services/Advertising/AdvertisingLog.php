<?php

namespace App\Services\Advertising;

use App\Models\AdvertisingOperation;
use Illuminate\Support\Collection;

class AdvertisingLog
{
    public static function grouped(AdvertisingOperation $root): ?array
    {
        if (! $root->relationLoaded('attempts') || $root->attempts->isEmpty()) {
            return null;
        }
        $attempts = $root->attempts->toBase()->sortBy('created_at')->keyBy('id');
        $nodes = self::nodes($root, $attempts);
        $planned = $confirmed = ['campaign' => 0, 'group' => 0, 'ad' => 0];
        foreach ($nodes as $node) {
            $resource = $node['step']['resource'];
            $planned[$resource]++;
            if ($node['result']) {
                $confirmed[$resource]++;
            }
        }
        $states = array_column($nodes, 'status');
        $status = match (true) {
            $nodes !== [] && $confirmed === $planned => 'succeeded',
            in_array('running', $states, true) => 'running',
            in_array('queued', $states, true) => 'queued',
            in_array('unknown', $states, true) => 'unknown',
            array_sum($confirmed) > 0 => 'partial',
            in_array('external', $states, true) => 'external',
            default => 'failed',
        };

        return compact('nodes', 'planned', 'confirmed', 'status', 'attempts');
    }

    private static function nodes(AdvertisingOperation $attempt, Collection $attempts): array
    {
        $after = $attempt->after ?? [];
        $replacement = $attempts->get($after['retry_id'] ?? '');
        if ($replacement) {
            return self::nodes($replacement, $attempts->except($attempt->id));
        }

        $reviewed = $attempt->before['configuracion_revisada'] ?? [];
        $progress = $attempt->compositionProgress();
        $incident = $progress['incident']['step'] ?? null;
        $failure = AdvertisingFailure::details($attempt);
        $unkeyed = [];
        foreach ($after['resultados'] ?? [] as $result) {
            if (! isset($result['step'])) {
                $unkeyed[$result['resource']][$result['name']][] = $result;
            }
        }
        $nodes = $replaced = [];
        foreach ($reviewed as $index => $step) {
            $key = $step['step'] ?? null;
            $resource = $step['resource'];
            $parent = $step['parent_step'] ?? '';
            if (! in_array($resource, ['campaign', 'group', 'ad'], true) || isset($replaced[$parent])) {
                continue;
            }
            $retry = $key ? $attempts->get($after['step_retries'][$key] ?? '') : null;
            if ($retry) {
                array_push($nodes, ...self::nodes($retry, $attempts->except($attempt->id)));
                $replaced[$key] = true;
                continue;
            }

            $result = $progress['done'][$key] ?? null;
            if ($result === null && ! empty($unkeyed[$resource][$step['name']])) {
                $result = array_shift($unkeyed[$resource][$step['name']]);
            }
            $isIncident = ($key !== null && $key === $incident)
                || ($incident === null && $index === 0 && in_array($attempt->status, ['failed', 'unknown', 'external'], true));
            $status = match (true) {
                $result !== null => 'confirmed',
                $isIncident && in_array($attempt->status, ['unknown', 'external'], true) => $attempt->status,
                $isIncident && isset($failure['code']) => 'rejected',
                $isIncident => 'interrupted',
                $key !== null && $key === ($progress['current']['step'] ?? null) => 'running',
                in_array($attempt->status, ['queued', 'running'], true) => 'queued',
                default => 'unsent',
            };
            $nodes[] = [
                'step' => $step, 'key' => $key, 'result' => $result, 'status' => $status, 'operation' => $attempt,
                'failure' => $isIncident ? $failure : [],
            ];
        }

        return $nodes;
    }
}
