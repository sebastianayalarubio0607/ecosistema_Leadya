<?php

namespace App\Http\Services\AiConnectors;

use App\Models\AiConnector;
use App\Models\AiConnectorAccessToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformBridge
{
    public function __construct(
        private PlatformBindings $bindings,
        private MetaAdsBridge $meta,
        private GoogleAdsBridge $google,
    ) {}

    public function tools(AiConnector $connector, AiConnectorAccessToken $token): array
    {
        $tools = [];
        foreach (array_keys($connector->platform_bindings ?? []) as $platform) {
            $resolved = $this->bindings->resolve($connector, $platform);
            foreach ($resolved['available'] as $name) {
                if ($token->hasScope(PlatformTools::CATALOG[$name][1])) {
                    $tools[] = PlatformTools::definition($name, $resolved['accounts']);
                }
            }
        }

        return $tools;
    }

    public function call(Request $request, AiConnector $connector, string $tool, array $params, bool $legacyForm = false): array
    {
        $token = $request->attributes->get('ai_connector_access_token');
        if (! $token?->hasScope(PlatformTools::CATALOG[$tool][1])) {
            throw new \DomainException('El token no tiene autorización para esta acción.');
        }
        $platform = PlatformTools::platform($tool);
        $binding = $this->bindings->resolve($connector, $platform);
        if (! in_array($tool, $binding['available'], true)) {
            throw new \DomainException($binding['blocked'][$tool] ?? 'Acción deshabilitada para este conector.');
        }
        $args = PlatformTools::validate($tool, $params['arguments'] ?? [], $binding['accounts'], (int) $connector->max_date_range_days);
        $provider = $platform === 'meta' ? $this->meta : $this->google;
        try {
            $result = $this->run($request, $connector, $tool, $params, $legacyForm, $args, $binding, $provider);
        } catch (PlatformAccessDenied $error) {
            $error->record($connector, $tool, $args['account']);
            throw $error;
        }
        if (! isset($result['inputRequests']) && data_get($result, 'structuredContent.status') !== 'cancelled') {
            \Illuminate\Support\Facades\Cache::forget(PlatformAccessDenied::key($connector, $tool, $args['account']));
        }

        return $result;
    }

    private function run(Request $request, AiConnector $connector, string $tool, array $params, bool $legacyForm, array $args, array $binding, MetaAdsBridge|GoogleAdsBridge $provider): array
    {
        $credential = $binding['credential'];
        $token = $request->attributes->get('ai_connector_access_token');
        $platform = PlatformTools::platform($tool);
        if (! PlatformTools::writes($tool)) {
            return $this->result($provider->report($credential, $tool, $args));
        }

        $meta = $params['_meta'] ?? [];
        $version = $meta['io.modelcontextprotocol/protocolVersion'] ?? $request->header('MCP-Protocol-Version');
        $elicitation = $meta['io.modelcontextprotocol/clientCapabilities']['elicitation'] ?? null;
        if (! $legacyForm && ($version !== '2026-07-28' || ! is_array($elicitation) || ($elicitation !== [] && ! array_key_exists('form', $elicitation)))) {
            throw new \DomainException('Para aprobar cambios en el chat, el cliente debe admitir confirmación por formulario MCP.');
        }

        $changes = DB::table('ai_connector_changes');
        $identity = hash('sha256', json_encode([$connector->id, $credential->id, $tool, $args], JSON_THROW_ON_ERROR));
        $state = $params['requestState'] ?? null;
        if ($state !== null || array_key_exists('inputResponses', $params)) {
            if (! is_string($state) || ! preg_match('/^[a-f0-9]{64}$/D', $state)) {
                throw new \DomainException('Confirmación inválida.');
            }
            $pending = $changes->where('state_hash', hash('sha256', $state))->where('ai_connector_id', $connector->id)
                ->where('access_token_id', $token->id)->where('identity_hash', $identity);
            $row = (clone $pending)->first();
            if (! $row || $row->status !== 'pending' || now()->gte($row->expires_at)) {
                throw new \DomainException('La propuesta caducó, cambió o ya fue procesada.');
            }
            if (data_get($params, 'inputResponses.approval.action') !== 'accept' ||
                data_get($params, 'inputResponses.approval.content.approve') !== true) {
                $pending->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);

                return $this->result(['status' => 'cancelled']);
            }
        }

        // También en la confirmación: releer el estado remoto y validar la misma propuesta.
        $plan = $provider->prepare($credential, $tool, $args);
        $fingerprint = hash('sha256', json_encode([$identity, $plan], JSON_THROW_ON_ERROR));
        if ($state === null) {
            if (DB::table('ai_connector_changes')->where('execution_key', $identity)->exists()) {
                throw new \DomainException('Hay una ejecución sin resultado confirmado. Verifica la cuenta antes de repetir el cambio.');
            }
            $state = bin2hex(random_bytes(32));
            $details = PlatformTools::changeDescription($tool, $args, $plan['context'], $binding['accounts'][$args['account']]);
            $changes->insert(['details' => $details, 'state_hash' => hash('sha256', $state), 'ai_connector_id' => $connector->id,
                'access_token_id' => $token->id, 'identity_hash' => $identity, 'fingerprint' => $fingerprint,
                'tool' => $tool, 'account' => $args['account'], 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addMinutes(5)]);

            return ['resultType' => 'input_required', 'requestState' => $state, 'inputRequests' => ['approval' => [
                'method' => 'elicitation/create', 'params' => ['mode' => 'form',
                    'message' => PlatformTools::PLATFORMS[$platform].' · '.PlatformTools::CATALOG[$tool][0]."\n".$details,
                    'requestedSchema' => ['type' => 'object', 'properties' => ['approve' => [
                        'type' => 'boolean', 'title' => 'Apruebo exactamente este cambio', 'default' => false,
                    ]], 'required' => ['approve']]],
            ]]];
        }

        if (! hash_equals($row->fingerprint, $fingerprint)) {
            $pending->where('status', 'pending')->update(['status' => 'stale', 'updated_at' => now()]);
            throw new \DomainException('Cambió el estado de la plataforma. Solicita una nueva propuesta.');
        }
        // La clave única y el cambio condicional reclaman la operación antes de la llamada externa.
        try {
            $claimed = DB::transaction(function () use ($pending, $identity, $connector, $token, $tool, $args, $credential, $platform) {
                $current = AiConnector::query()->lockForUpdate()->find($connector->id);
                $currentToken = $token->fresh(['connector']);
                if (! $current?->is_active || ! $currentToken?->isUsable() || ! $currentToken->hasScope(PlatformTools::CATALOG[$tool][1])) {
                    throw new \DomainException('El acceso ha sido revocado.');
                }
                $binding = $this->bindings->resolve($current, $platform);
                if ($binding['credential']?->id !== $credential->id || ! array_key_exists($args['account'], $binding['accounts']) || ! in_array($tool, $binding['available'], true)) {
                    throw new \DomainException('Cambió la autorización para este recurso.');
                }
                $count = (clone $pending)->where('status', 'pending')->where('expires_at', '>', now())
                    ->update(['status' => 'sending', 'execution_key' => $identity, 'updated_at' => now()]);
                if ($count) {
                    DB::table('ai_connector_changes')->where('identity_hash', $identity)->where('status', 'pending')
                        ->update(['status' => 'superseded', 'updated_at' => now()]);
                }

                return $count;
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw new \DomainException('Ya existe una ejecución de este cambio pendiente de verificar.');
        }
        if ($claimed !== 1) {
            throw new \DomainException('La propuesta ya se consumió o expiró.');
        }
        try {
            $payload = $provider->execute($credential, $plan);
        } catch (\DomainException $e) {
            $pending->update(['status' => 'rejected', 'execution_key' => null, 'updated_at' => now()]);
            throw $e;
        } catch (\Throwable) {
            $pending->update(['status' => 'unknown', 'updated_at' => now()]);
            throw new \DomainException('Resultado sin confirmar. Verifica el estado en la plataforma. El puente ha bloqueado el reenvío.');
        }
        $pending->update(['status' => 'applied', 'execution_key' => null, 'updated_at' => now()]);

        return $this->result(['status' => 'applied', 'account' => $args['account']] + $payload);
    }

    private function result(array $payload): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]],
            'structuredContent' => $payload, 'isError' => false];
    }
}
