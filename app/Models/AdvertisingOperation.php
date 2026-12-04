<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdvertisingOperation extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['command', 'before', 'after'];

    protected $casts = [
        'command' => 'encrypted:array',
        'before' => 'encrypted:array',
        'after' => 'encrypted:array',
        'alert_at' => 'datetime',
        'read_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function attempts(): HasMany
    {
        return $this->hasMany(self::class, 'log_id');
    }

    public function compositionProgress(): array
    {
        $planned = $confirmed = ['campaign' => 0, 'group' => 0, 'ad' => 0];
        $steps = $this->before['configuracion_revisada'] ?? [];
        $results = $this->after['resultados'] ?? [];
        $groupKeys = $adParents = $done = [];
        foreach ($steps as $step) {
            $resource = $step['resource'];
            if (! isset($planned[$resource])) {
                continue;
            }
            $planned[$resource]++;
            if ($resource === 'group' && isset($step['step'])) {
                $groupKeys[] = $step['step'];
            }
            if ($resource === 'ad' && isset($step['parent_step'])) {
                $adParents[] = $step['parent_step'];
            }
        }
        foreach ($results as $result) {
            $resource = $result['resource'];
            if (isset($confirmed[$resource])) {
                $confirmed[$resource]++;
                if (isset($result['step'])) {
                    $done[$result['step']] = $result;
                }
            }
        }
        $emptyGroups = $planned['ad'] === 0 ? $planned['group'] : count(array_diff($groupKeys, $adParents));

        return [
            'planned' => $planned, 'confirmed' => $confirmed, 'done' => $done, 'empty_groups' => $emptyGroups,
            'current' => $this->after['en_proceso'] ?? [], 'incident' => $this->after['error'] ?? [],
        ];
    }

    public function pendingTarget(string $key): ?array
    {
        if ($this->status !== 'partial' || $this->action !== 'compose'
            || ! preg_match('/^(?:groups\.\d+(?:\.ads\.\d+)?|ads\.\d+)$/D', $key)) {
            return null;
        }
        $progress = $this->compositionProgress();
        $steps = array_column($this->before['configuracion_revisada'] ?? [], null, 'step');
        $step = $steps[$key] ?? null;
        if (! $step || isset($progress['done'][$key]) || ! in_array($step['resource'], ['group', 'ad'], true)) {
            return null;
        }
        $parentKey = $step['parent_step'] ?? null;
        $parentResource = $step['resource'] === 'group' ? 'campaign' : 'group';
        if ($parentKey !== null && ($progress['done'][$parentKey]['resource'] ?? null) !== $parentResource) {
            return null;
        }
        $parent = $parentKey === null
            ? ($step['parent_id'] ?? $this->command['draft']['parent'] ?? null)
            : ($progress['done'][$parentKey]['id'] ?? null);
        if (! ctype_digit((string) $parent)) {
            return null;
        }

        return ['resource' => $step['resource'], 'parent' => (string) $parent];
    }

    public function canCorrect(User $actor, ?string $key = null): bool
    {
        $eligible = $key === null
            ? $this->status === 'failed' && in_array($this->action, ['compose', 'duplicate'], true)
                && (! empty($this->before['configuracion_revisada']) || $this->command !== null)
                && $this->resource_id === null && empty($this->after['resultados']) && empty($this->after['retry_id'])
            : empty($this->after['step_retries'][$key]) && $this->pendingTarget($key) !== null;

        return $this->platform === 'meta' && $eligible
            && ((int) $this->actor_user_id === (int) $actor->id || $actor->hasPermission('leadsya.gestion_publicitaria.auditoria'))
            && $actor->hasPermission('leadsya.gestion_publicitaria.ver')
            && $actor->hasPermission('leadsya.gestion_publicitaria.crear')
            && $actor->hasPermission('leadsya.gestion_publicitaria.publicar');
    }
}
