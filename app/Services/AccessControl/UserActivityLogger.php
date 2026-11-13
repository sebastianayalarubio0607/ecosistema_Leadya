<?php

namespace App\Services\AccessControl;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class UserActivityLogger
{
    /** Persist an actor-attributed audit entry without storing changed field values. */
    public function record(User $actor, string $action, Model $subject, array $changedFields = []): void
    {
        $request = request();
        $fields = collect($changedFields)
            ->map(fn ($field) => (string) $field)
            ->reject(fn (string $field) => $this->isSensitive($field) || in_array($field, ['created_at', 'updated_at'], true))
            ->unique()
            ->values()
            ->all();

        DB::table('user_activity_logs')->insert([
            'actor_user_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_email' => $actor->email,
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey() === null ? null : (string) $subject->getKey(),
            'changed_fields' => $fields === [] ? null : json_encode($fields, JSON_THROW_ON_ERROR),
            'request_path' => $request->path(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'created_at' => now(),
        ]);
    }

    /** Audit model lifecycle events from authenticated web requests. */
    public function recordModelMutation(string $action, Model $subject, array $changedFields): void
    {
        $actor = auth()->user();
        if (! $actor instanceof User || $subject instanceof User || $subject instanceof UserActivityLog) {
            return;
        }

        $this->record($actor, $action, $subject, $changedFields);
    }

    private function isSensitive(string $field): bool
    {
        return preg_match('/password|secret|token|credential|authorization|private|api.?key/i', $field) === 1;
    }
}
