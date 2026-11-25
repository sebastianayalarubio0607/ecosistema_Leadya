<?php

namespace App\Services\Advertising;

use App\Jobs\PublishAdvertisingOperation;
use App\Models\AdvertisingOperation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AdvertisingOperations
{
    public const PERMISSIONS = ['create' => 'crear', 'update' => 'actualizar', 'activate' => 'activar', 'pause' => 'pausar', 'remove' => 'eliminar'];

    public function __construct(
        private AdvertisingAccounts $accounts,
        private AdvertisingEditor $editor,
        private GoogleAdvertising $google,
        private MetaAdvertising $meta,
        private CampaignCreationForm $campaignForm,
    ) {}

    public function provider(string $platform): MetaAdvertising|GoogleAdvertising
    {
        return $platform === 'meta' ? $this->meta : $this->google;
    }

    public function enqueue(User $actor, AdvertisingAccount $account, string $resource, string $action, ?string $id, string $operationId, array $command): AdvertisingOperation
    {
        $this->authorize($actor, $account, $resource, $action);
        return DB::transaction(function () use ($actor, $account, $resource, $action, $id, $operationId, $command) {
            $operation = $this->record($actor, $account, $resource, $action, $id, $operationId, [
                'status' => 'queued', 'command' => $command + ['session_version' => (int) $actor->session_version],
            ]);
            if ($operation->wasRecentlyCreated) {
                PublishAdvertisingOperation::dispatch($operation->id, $account->platform, $account->id)
                    ->onConnection('advertising')->beforeCommit();
            }

            return $operation;
        });
    }

    public function recordExternal(User $actor, AdvertisingAccount $account, string $resource, ?string $id, string $operationId, string $reason): void
    {
        $this->record($actor, $account, $resource, 'external', $id, $operationId, [
            'status' => 'external', 'message' => $reason, 'alert_at' => now(), 'finished_at' => now(),
        ]);
    }

    public function run(string $id): void
    {
        $claimed = AdvertisingOperation::whereKey($id)->where('status', 'queued')->update(['status' => 'running', 'updated_at' => now()]);
        if ($claimed !== 1) {
            return;
        }

        $operation = AdvertisingOperation::findOrFail($id);
        try {
            $actor = User::find($operation->actor_user_id);
            $raw = $operation->command;
            abort_unless($actor && $actor->estado_logueo === 'activo' && $actor->estado_suscripcion
                && (int) $actor->session_version === ($raw['session_version'] ?? null), 403, 'El acceso del usuario cambió antes de publicar la operación.');
            $account = $this->accounts->resolve($actor, $operation->customer_id, $operation->platform, $operation->account, $operation->page_id);
            $this->authorize($actor, $account, $operation->resource, $operation->action);
            $provider = $this->provider($account->platform);
            $before = $operation->resource_id ? $provider->find($account, $operation->resource, $operation->resource_id)['data'] : null;
            $operation->before = $before === null ? null : $this->redact($before);
            $operation->saveQuietly();
            if (isset($raw['snapshot']) && $raw['snapshot'] !== $this->snapshot($before)) {
                $this->finish($operation, 'failed', 'El recurso cambió desde que abriste el editor. Recarga la configuración y revisa los cambios antes de guardar.', alert: true);

                return;
            }
            $payload = $operation->resource === 'campaign' && $operation->action === 'create' && isset($raw['campaign'])
                ? $this->campaignForm->payload($account, $raw['campaign'], $raw['campaign_currency'] ?? null, publishing: true)
                : $this->editor->payload($account->platform, $operation->resource, $operation->action === 'create', $raw['advanced'] ?? null, $raw['values'] ?? []);
            if (isset($raw['media'])) {
                $payload['media'] = $raw['media'];
            }
            $result = $provider->mutate($account, $operation->resource, $operation->action, $operation->resource_id, $payload, $before);
            $operation->resource_id = $result['id'];
            $after = $result['after'];
            if (isset($payload['currency'])) {
                $after['currency'] = $payload['currency']['code'];
            }
            $operation->after = $this->redact($after);
            $warning = $result['warning'] ?? null;
            $this->finish($operation, 'succeeded', $warning ?? 'La plataforma confirmó la operación.', $result['request_id'], (bool) $warning);
        } catch (AdvertisingApiException $exception) {
            $status = $exception->unknown ? 'unknown' : ($exception->external ? 'external' : 'failed');
            $this->finish($operation, $status, $exception->getMessage(), $exception->requestId, alert: true);
        } catch (ValidationException $exception) {
            $this->finish($operation, 'failed', $exception->validator->errors()->first(), alert: true);
        } catch (HttpExceptionInterface $exception) {
            $this->finish($operation, 'failed', $exception->getMessage() ?: 'Ya no tienes acceso a la cuenta o el recurso no está disponible.', alert: true);
        } catch (\Throwable $exception) {
            Log::error('Advertising job did not complete', ['operation_id' => $id, 'exception' => $exception::class]);
            $this->finish($operation, 'unknown', 'No se pudo confirmar la operación. Consulta la plataforma antes de repetirla.', alert: true);
        }
    }

    public function interrupted(string $id): void
    {
        $operation = AdvertisingOperation::whereKey($id)->whereIn('status', ['queued', 'running'])->first();
        if ($operation) {
            if ($operation->status === 'queued') {
                $this->finish($operation, 'failed', 'La operación venció en la cola. Ningún cambio se envió a la plataforma.', alert: true);
            } else {
                $this->finish($operation, 'unknown', 'La publicación se interrumpió. Consulta la plataforma antes de repetirla.', alert: true);
            }
        }
    }

    public function snapshot(?array $data): string
    {
        return hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function redact(array $data): array
    {
        foreach ($data as $key => &$value) {
            if (is_string($key) && preg_match('/token|secret|password|credential|authorization|api.?key|googleCloudProject|webhook|^(data|bytes)$|base64/i', $key)) {
                $value = '[oculto]';
            } elseif (is_array($value) || is_object($value)) {
                $value = $this->redact((array) $value);
            }
        }
        unset($value);

        return $data;
    }

    private function authorize(User $actor, AdvertisingAccount $account, string $resource, string $action): void
    {
        abort_unless($actor->hasPermission('leadsya.gestion_publicitaria.ver'), 403);
        abort_unless(isset($this->editor->resources($account->platform)[$resource]) && $this->editor->supports($account->platform, $resource, $action), 422, 'Esta operación no es compatible con el recurso.');
        abort_unless($actor->hasPermission('leadsya.gestion_publicitaria.'.self::PERMISSIONS[$action]), 403);
        if (in_array($action, ['create', 'update'], true)) {
            abort_unless($actor->hasPermission('leadsya.gestion_publicitaria.publicar'), 403);
        }
        $this->accounts->authorizeWrite($actor, $account);
    }

    private function record(User $actor, AdvertisingAccount $account, string $resource, string $action, ?string $resourceId, string $id, array $attributes): AdvertisingOperation
    {
        $operation = AdvertisingOperation::withoutEvents(fn () => AdvertisingOperation::firstOrCreate(['id' => $id], $attributes + [
            'actor_user_id' => $actor->id,
            'actor_name' => $actor->name,
            'customer_id' => $account->customer->id,
            'platform' => $account->platform,
            'account' => $account->id,
            'resource' => $resource,
            'resource_id' => $resourceId,
            'page_id' => $account->page?->meta_page_id,
            'action' => $action,
        ]));
        abort_unless((int) $operation->actor_user_id === (int) $actor->id && (int) $operation->customer_id === (int) $account->customer->id
            && $operation->platform === $account->platform && $operation->account === $account->id && $operation->resource === $resource
            && $operation->page_id === ($account->page ? (string) $account->page->meta_page_id : null)
            && $operation->action === $action && ($action === 'create' || $operation->resource_id === $resourceId), 409);

        return $operation;
    }

    private function finish(AdvertisingOperation $operation, string $status, string $message, ?string $requestId = null, bool $alert = false): void
    {
        $operation->forceFill([
            'status' => $status,
            'message' => mb_substr($message, 0, 1500),
            'provider_request_id' => $requestId ? mb_substr($requestId, 0, 140) : null,
            'command' => null,
            'finished_at' => now(),
            'alert_at' => $alert ? now() : null,
        ])->saveQuietly();
    }
}
