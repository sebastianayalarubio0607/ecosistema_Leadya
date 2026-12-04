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
    public const PERMISSIONS = ['create' => 'crear', 'compose' => 'crear', 'duplicate' => 'crear', 'update' => 'actualizar', 'activate' => 'activar', 'pause' => 'pausar', 'remove' => 'eliminar'];
    private const COMPOSER_ACTIONS = ['compose', 'duplicate'];

    public function __construct(
        private AdvertisingAccounts $accounts,
        private AdvertisingEditor $editor,
        private GoogleAdvertising $google,
        private MetaAdvertising $meta,
        private CampaignCreationForm $campaignForm,
        private MetaComposition $composer,
    ) {}

    public function provider(string $platform): MetaAdvertising|GoogleAdvertising
    {
        return $platform === 'meta' ? $this->meta : $this->google;
    }

    public function enqueue(User $actor, AdvertisingAccount $account, string $resource, string $action, ?string $id, string $operationId, array $command): AdvertisingOperation
    {
        $this->authorize($actor, $account, $resource, $action);
        return DB::transaction(function () use ($actor, $account, $resource, $action, $id, $operationId, $command) {
            $attributes = ['status' => 'queued', 'command' => $command + ['session_version' => (int) $actor->session_version]];
            if (in_array($action, self::COMPOSER_ACTIONS, true)) {
                $attributes['before'] = ['configuracion_revisada' => $command['summary']];
                if (isset($command['retry_of'])) {
                    $attributes['before']['reintento_de'] = $command['retry_of'];
                    $attributes['log_id'] = $command['log_id'] ?? $command['retry_of'];
                    if (isset($command['retry_of_step'])) {
                        $attributes['before']['paso_reintentado'] = $command['retry_of_step'];
                    }
                }
            }
            $operation = $this->record($actor, $account, $resource, $action, $id, $operationId, $attributes);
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
        $stage = [];
        try {
            $actor = User::find($operation->actor_user_id);
            $raw = $operation->command;
            abort_unless($actor && $actor->estado_logueo === 'activo' && $actor->estado_suscripcion
                && (int) $actor->session_version === ($raw['session_version'] ?? null), 403, 'El acceso del usuario cambió antes de publicar la operación.');
            $account = $this->accounts->resolve($actor, $operation->customer_id, $operation->platform, $operation->account, $operation->page_id);
            $this->authorize($actor, $account, $operation->resource, $operation->action);
            if (in_array($operation->action, self::COMPOSER_ACTIONS, true)) {
                $this->publishComposition($operation, $actor, $account, $raw['plan'], function (array $step) use (&$stage): void {
                    $stage = $step;
                });

                return;
            }
            $provider = $this->provider($account->platform);
            $before = $operation->resource_id ? $provider->find($account, $operation->resource, $operation->resource_id, isset($raw['structured']))['data'] : null;
            $operation->before = $before === null ? null : $this->redact($before);
            $operation->saveQuietly();
            if (isset($raw['snapshot']) && $raw['snapshot'] !== $this->snapshot($before)) {
                $this->finish($operation, 'failed', 'El recurso cambió desde que abriste el editor. Recarga la configuración y revisa los cambios antes de guardar.', alert: true);

                return;
            }
            $payload = $operation->resource === 'campaign' && $operation->action === 'create' && isset($raw['campaign'])
                ? $this->campaignForm->payload($account, $raw['campaign'], $raw['campaign_currency'] ?? null, publishing: true)
                : $this->editor->payload(
                    $account->platform, $operation->resource, $operation->action === 'create', $raw['advanced'] ?? null, $raw['values'] ?? [],
                    $account, $raw['form_currency'] ?? null, $before, isset($raw['structured']), $raw['geo'] ?? null,
                );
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
            $this->finish($operation, $status, $exception->getMessage(), $exception->requestId, alert: true, diagnostic: $exception->diagnostic + $stage);
        } catch (ValidationException $exception) {
            $this->finish($operation, 'failed', $exception->validator->errors()->first(), alert: true, diagnostic: $stage + ['fields' => array_keys($exception->errors())]);
        } catch (HttpExceptionInterface $exception) {
            $this->finish($operation, 'failed', $exception->getMessage() ?: 'Ya no tienes acceso a la cuenta o el recurso no está disponible.', alert: true, diagnostic: $stage);
        } catch (\Throwable $exception) {
            Log::error('Advertising job did not complete', ['operation_id' => $id, 'exception' => $exception::class]);
            $this->finish($operation, 'unknown', 'No se pudo confirmar la operación. Consulta la plataforma antes de repetirla.', alert: true, diagnostic: $stage);
        }
    }

    private function publishComposition(AdvertisingOperation $operation, User $actor, AdvertisingAccount $account, array $plan, \Closure $started): void
    {
        $requestId = null;
        $count = $this->composer->publish($actor, $account, $plan, function (string $resource, string $name, array $result, ?string $parent, string $key) use ($operation, &$requestId): void {
            $requestId = $result['request_id'] ?? $requestId;
            $after = $operation->after ?? [];
            $after['resultados'][] = array_filter(['step' => $key, 'resource' => $resource, 'name' => $name, 'id' => $result['id'], 'parent' => $parent, 'reference' => $result['request_id'] ?? null]);
            unset($after['en_proceso']);
            if ($resource === $operation->resource && $operation->resource_id === null) {
                $operation->resource_id = $result['id'];
            }
            $operation->after = $after;
            $operation->saveQuietly();
        }, function (array $step) use ($operation, $started): void {
            $started($step);
            $operation->after = array_replace($operation->after ?? [], ['en_proceso' => $step]);
            $operation->saveQuietly();
        });
        $message = $operation->action === 'duplicate' ? 'Meta confirmó la copia de ' : 'Meta confirmó la creación de ';
        $message .= $count === 1 ? '1 recurso pausado.' : $count.' recursos pausados.';
        $warning = $operation->action === 'compose' && $operation->resource === 'group' && $operation->compositionProgress()['empty_groups'] > 0;
        $this->finish($operation, 'succeeded', $message, $requestId, alert: $warning);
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

    public function authorize(User $actor, AdvertisingAccount $account, string $resource, string $action): void
    {
        abort_unless($actor->hasPermission('leadsya.gestion_publicitaria.ver'), 403);
        $composed = in_array($action, self::COMPOSER_ACTIONS, true);
        $supported = $composed
            ? $account->platform === 'meta' && in_array($resource, ['campaign', 'group', 'ad'], true)
            : isset($this->editor->resources($account->platform)[$resource]) && $this->editor->supports($account->platform, $resource, $action);
        abort_unless($supported, 422, 'Esta operación no es compatible con el recurso.');
        abort_unless($actor->hasPermission('leadsya.gestion_publicitaria.'.self::PERMISSIONS[$action]), 403);
        if ($composed || in_array($action, ['create', 'update'], true)) {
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
            && $operation->action === $action && ($action === 'create' || in_array($action, self::COMPOSER_ACTIONS, true) || $operation->resource_id === $resourceId), 409);

        return $operation;
    }

    private function finish(AdvertisingOperation $operation, string $status, string $message, ?string $requestId = null, bool $alert = false, array $diagnostic = []): void
    {
        $isComposition = in_array($operation->action, self::COMPOSER_ACTIONS, true);
        $after = $operation->after ?? [];
        if ($isComposition && $status !== 'succeeded' && $alert && ! empty($after['resultados'])) {
            $status = $status === 'unknown' ? 'unknown' : 'partial';
            $message .= ' Meta ya confirmó parte de los recursos. Revisa el historial antes de volver a enviarlos.';
        }
        if ($isComposition && $status !== 'succeeded') {
            $diagnostic += $after['en_proceso'] ?? [];
        }
        unset($after['en_proceso']);
        $recovery = null;
        if (($status === 'failed' && $isComposition && $operation->resource_id === null)
            || ($status === 'partial' && $operation->action === 'compose')) {
            $command = $operation->command;
            if (isset($command['draft'])) {
                $uploads = [];
                foreach ($command['plan']['steps'] as $key => $step) {
                    if (isset($step['media'])) {
                        $uploads[$key] = ['bytes' => $step['media'], 'name' => $step['summary']['Recursos']];
                    }
                }
                $recovery = ['draft' => $command['draft'], 'uploads' => $uploads];
            }
        }
        if ($diagnostic !== []) {
            $after['error'] = $diagnostic;
        }
        $operation->after = $after ?: null;
        $operation->forceFill([
            'status' => $status,
            'message' => mb_substr($message, 0, 1500),
            'provider_request_id' => $requestId ? mb_substr($requestId, 0, 140) : null,
            'command' => $recovery,
            'finished_at' => now(),
            'alert_at' => $alert ? now() : null,
        ])->saveQuietly();
        if ($isComposition && $alert) {
            $progress = $operation->compositionProgress();
            Log::warning('Resultado incompleto de la publicación en Meta', [
                'operation_id' => $operation->id,
                'account' => $operation->account,
                'status' => $status,
                'step' => $diagnostic['step'] ?? null,
                'meta_code' => $diagnostic['code'] ?? null,
                'meta_subcode' => $diagnostic['subcode'] ?? null,
                'provider_request_id' => $operation->provider_request_id,
                'planned' => $progress['planned'],
                'confirmed' => $progress['confirmed'],
                'empty_groups' => $progress['empty_groups'],
            ]);
        }
    }
}
