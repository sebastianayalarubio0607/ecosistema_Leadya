<?php

namespace App\Http\Services\AiConnectors;

use App\Models\AiConnector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AiConnectorMcpServerService
{
    private const SUPPORTED_PROTOCOL_VERSIONS = [
        '2026-07-28',
        '2025-11-25',
        '2025-06-18',
        '2025-03-26',
    ];

    public function __construct(
        private readonly AiConnectorGeneralLeadsToolService $tools,
        private readonly AiConnectorQueryCacheService $cache,
        private readonly AiConnectorRateLimitService $rateLimit,
        private readonly AiConnectorQueryAuditService $audit,
        private readonly PlatformBridge $bridge,
        private readonly ConversionDeliveryService $deliveries,
    ) {}

    public function handle(Request $request, AiConnector $connector): Response
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || ! isset($payload['jsonrpc']) || $payload['jsonrpc'] !== '2.0') {
            return $this->error(null, -32600, 'Solicitud JSON-RPC invalida.', 400);
        }

        if (! isset($payload['method']) && (isset($payload['result']) || isset($payload['error']))) {
            return ChatConfirmation::reply($request, $payload);
        }

        $transportError = $this->validateTransportHeaders($request, $payload);
        if ($transportError) {
            return $transportError;
        }

        $id = $payload['id'] ?? null;
        $method = (string) ($payload['method'] ?? '');
        $protocolVersion = $this->requestedProtocolVersion($request, $payload) ?: '2025-06-18';

        if (! array_key_exists('id', $payload)) {
            return response('', 202);
        }

        $token = $request->attributes->get('ai_connector_access_token');
        $response = match ($method) {
            'server/discover' => $this->result($id, [
                'resultType' => 'complete', 'supportedVersions' => self::SUPPORTED_PROTOCOL_VERSIONS,
                'capabilities' => ['tools' => (object) []], 'ttlMs' => 0, 'cacheScope' => 'private',
                '_meta' => ['io.modelcontextprotocol/serverInfo' => ['name' => 'LeadsQuality', 'version' => '1.1.0']],
            ]),
            'initialize' => $this->result($id, [
                'protocolVersion' => $protocolVersion,
                'capabilities' => [
                    'tools' => ['listChanged' => false],
                ],
                'serverInfo' => [
                    'name' => 'Leadsya Conectores IA',
                    'version' => '1.0.0',
                ],
                'instructions' => 'Consulta las herramientas habilitadas para este conector. Los cambios requieren aprobación en el chat.',
            ]),
            'ping' => $this->result($id, []),
            'tools/list' => $this->result($id, [
                'tools' => array_merge(
                    $token?->hasScope(AiConnectorCredentialService::READ_SCOPE) ? $this->tools->tools($connector) : [],
                    $token ? $this->deliveries->definitions($connector, $token) : [],
                    $token ? $this->bridge->tools($connector, $token) : [],
                ),
            ]),
            'tools/call' => $this->callTool($request, $connector, $id, (array) ($payload['params'] ?? [])),
            default => $this->error($id, -32601, 'Metodo MCP no soportado.', 404),
        };
        if ($protocolVersion === '2026-07-28' && $response instanceof JsonResponse) {
            $body = $response->getData(true);
            if (isset($body['result']) && ! isset($body['result']['resultType'])) {
                $body['result']['resultType'] = 'complete';
                if ($method === 'tools/list') {
                    $body['result'] += ['ttlMs' => 0, 'cacheScope' => 'private'];
                }
                $response->setData($body);
            }
        }
        if ($method === 'initialize') {
            return ChatConfirmation::initialize($request, (array) ($payload['params'] ?? []), $protocolVersion, $response);
        }
        return $response;
    }

    private function callTool(Request $request, AiConnector $connector, mixed $id, array $params): Response
    {
        $name = (string) ($params['name'] ?? '');
        $arguments = (array) ($params['arguments'] ?? []);
        $startedAt = microtime(true);
        $queryHash = $this->cache->queryHash($name, $arguments);

        try {
            if ($name === '') {
                throw new \InvalidArgumentException('El nombre de la herramienta es requerido.');
            }

            if (isset(PlatformTools::CATALOG[$name])) {
                $this->rateLimit->assertAllowed($connector);
                $legacy = PlatformTools::writes($name) ? ChatConfirmation::version($request) : null;
                if ($legacy && (array_key_exists('requestState', $params) || array_key_exists('inputResponses', $params))) {
                    throw new \DomainException('La confirmación debe responder al formulario de la conversación.');
                }
                $result = $this->bridge->call($request, $connector, $name, $params, $legacy !== null);
                $status = isset($result['inputRequests']) ? 'proposed' : ($result['structuredContent']['status'] ?? 'ok');
                $this->audit->log($connector, $name, $queryHash, $status, (int) round((microtime(true) - $startedAt) * 1000), false, $request);
                if ($legacy && isset($result['inputRequests'])) {
                    return ChatConfirmation::stream($request, $id, $result, function ($current, $answer) use ($request, $name, $params, $result, $queryHash) {
                        $start = microtime(true);
                        try {
                            $reply = $this->bridge->call($request, $current, $name, $params + [
                                'requestState' => $result['requestState'], 'inputResponses' => ['approval' => $answer],
                            ], true);
                            $status = $reply['structuredContent']['status'];
                            return $reply;
                        } finally {
                            $this->audit->log($current, $name, $queryHash, $status ?? 'error', (int) ((microtime(true) - $start) * 1000), false, $request);
                        }
                    });
                }
                return $this->result($id, $result);
            }
            $deliveryScope = AiConnectorCredentialService::DELIVERY_SCOPES[$name] ?? null;
            $token = $request->attributes->get('ai_connector_access_token');
            $allowed = $deliveryScope ? $token?->allowsDelivery($connector, $name)
                : $token?->hasScope(AiConnectorCredentialService::READ_SCOPE) && $connector->allowsTool($name);
            if (! $allowed) {
                throw new \InvalidArgumentException('Esta herramienta no esta habilitada para el conector.');
            }

            $normalized = $deliveryScope
                ? $this->deliveries->normalize($connector, $name, $arguments)
                : $this->tools->normalizeArguments($connector, $arguments, $this->extraAllowedArguments($name));

            $result = $this->cache->remember($connector, $name, $normalized, function () use ($connector, $name, $arguments, $deliveryScope, $normalized) {
                $this->rateLimit->assertAllowed($connector);

                return $deliveryScope
                    ? $this->deliveries->read($connector, $name, $normalized)
                    : $this->tools->call($connector, $name, $arguments);
            });

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->audit->log($connector, $name, $result['query_hash'], 'ok', $durationMs, $result['cache_hit'], $request);

            return $this->result($id, [
                'content' => [[
                    'type' => 'text',
                    'text' => json_encode($result['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]],
                'structuredContent' => $result['payload'],
                'isError' => false,
            ]);
        } catch (AiConnectorRateLimitException $exception) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->audit->log($connector, $name ?: 'unknown', $queryHash, 'rate_limited', $durationMs, false, $request, $exception->getMessage());

            return $this->error($id, -32029, $exception->getMessage(), 429, [
                'retry_after' => $exception->retryAfter,
            ], ['Retry-After' => (string) $exception->retryAfter]);
        } catch (\Throwable $exception) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $message = $exception->getMessage();
            if (isset(AiConnectorCredentialService::DELIVERY_SCOPES[$name]) && ! ($exception instanceof \InvalidArgumentException || $exception instanceof \Illuminate\Validation\ValidationException)) {
                report($exception);
                $message = 'No se pudieron consultar los registros de envíos.';
            }
            if (isset(PlatformTools::CATALOG[$name]) && ! ($exception instanceof \DomainException || $exception instanceof \InvalidArgumentException || $exception instanceof \Illuminate\Validation\ValidationException)) {
                $message = 'No se pudo completar la operación con la plataforma.';
            }
            $this->audit->log($connector, mb_substr($name ?: 'unknown', 0, 80), $queryHash, 'error', $durationMs, false, $request, $message);

            return $this->result($id, [
                'content' => [[
                    'type' => 'text',
                    'text' => $message,
                ]],
                'structuredContent' => [
                    'error' => $message,
                ],
                'isError' => true,
            ]);
        }
    }

    private function validateTransportHeaders(Request $request, array $payload): ?JsonResponse
    {
        $protocol = $request->header('MCP-Protocol-Version');
        $bodyProtocol = $this->bodyProtocolVersion($payload);

        if ($protocol && $bodyProtocol && $protocol !== $bodyProtocol) {
            return $this->error($payload['id'] ?? null, -32600, 'La version MCP del header no coincide con la version del cuerpo.', 400);
        }

        $requestedProtocol = $protocol ?: $bodyProtocol;
        if ($requestedProtocol && ! in_array($requestedProtocol, self::SUPPORTED_PROTOCOL_VERSIONS, true)) {
            return $this->error($payload['id'] ?? null, -32022, 'Version de protocolo MCP no soportada.', 400, [
                'requested' => $requestedProtocol,
                'supported' => self::SUPPORTED_PROTOCOL_VERSIONS,
            ]);
        }

        $methodHeader = $request->header('Mcp-Method');
        if ($methodHeader && $methodHeader !== ($payload['method'] ?? null)) {
            return $this->error($payload['id'] ?? null, -32600, 'El header Mcp-Method no coincide con el metodo JSON-RPC.', 400);
        }

        if (($payload['method'] ?? null) === 'tools/call') {
            $nameHeader = $request->header('Mcp-Name');
            $name = data_get($payload, 'params.name');

            if ($nameHeader && $this->decodeHeaderValue($nameHeader) !== $name) {
                return $this->error($payload['id'] ?? null, -32600, 'El header Mcp-Name no coincide con la herramienta solicitada.', 400);
            }
        }

        return null;
    }

    private function requestedProtocolVersion(Request $request, array $payload): ?string
    {
        return $request->header('MCP-Protocol-Version') ?: $this->bodyProtocolVersion($payload);
    }

    private function bodyProtocolVersion(array $payload): ?string
    {
        $meta = data_get($payload, 'params._meta');
        $metaProtocol = is_array($meta)
            ? ($meta['io.modelcontextprotocol/protocolVersion'] ?? null)
            : null;

        return $metaProtocol ?: data_get($payload, 'params.protocolVersion');
    }

    private function extraAllowedArguments(string $tool): array
    {
        return match ($tool) {
            AiConnector::TOOL_SNAPSHOT => ['include_costs'],
            AiConnector::TOOL_AD_METRICS => ['section', 'sort', 'dir'],
            default => [],
        };
    }

    private function decodeHeaderValue(string $value): string
    {
        if (str_starts_with($value, '=?base64?') && str_ends_with($value, '?=')) {
            $decoded = base64_decode(substr($value, 10, -2), true);

            return $decoded === false ? $value : $decoded;
        }

        return $value;
    }

    private function result(mixed $id, array $result): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ]);
    }

    private function error(mixed $id, int $code, string $message, int $status, array $data = [], array $headers = []): JsonResponse
    {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($data !== []) {
            $error['data'] = $data;
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => $error,
        ], $status, $headers);
    }
}
