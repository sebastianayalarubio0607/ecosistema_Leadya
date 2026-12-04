<?php

namespace App\Http\Services\AiConnectors;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Adaptación de elicitation/create al transporte HTTP de las revisiones MCP de 2025. */
class ChatConfirmation
{
    public static function initialize(Request $request, array $params, string $version, Response $response): Response
    {
        $token = $request->attributes->get('ai_connector_access_token');
        $cap = $params['capabilities']['elicitation'] ?? null;
        if ($token && in_array($version, ['2025-11-25', '2025-06-18'], true) && is_array($cap) && ($cap === [] || isset($cap['form']))) {
            $session = bin2hex(random_bytes(24));
            Cache::put("ai-mcp:session:{$token->id}:{$session}", $version, $token->expires_at);
            $response->headers->set('Mcp-Session-Id', $session);
        }

        return $response;
    }

    public static function version(Request $request): ?string
    {
        $session = $request->header('Mcp-Session-Id', '');
        $token = $request->attributes->get('ai_connector_access_token');
        if (! $token || ! preg_match('/^[0-9a-f]{48}$/D', $session)) {
            return null;
        }

        return Cache::get("ai-mcp:session:{$token->id}:{$session}");
    }

    private static function key(Request $request, string $id): string
    {
        $token = $request->attributes->get('ai_connector_access_token');

        return 'ai-mcp:elicitation:'.$token->id.':'.$request->header('Mcp-Session-Id').':'.$id;
    }

    public static function reply(Request $request, array $payload): Response
    {
        $id = $payload['id'] ?? null;
        if (! is_string($id) || ! preg_match('/^[0-9a-f]{48}$/D', $id) || ! self::version($request)) {
            return response('', 404);
        }
        $key = self::key($request, $id);
        if (! Cache::has($key) || ! Cache::add($key.':answer', [
            'action' => data_get($payload, 'result.action'),
            'content' => ['approve' => data_get($payload, 'result.content.approve') === true],
        ], 90)) {
            return response('', 404);
        }

        return response('', 202);
    }

    public static function stream(Request $request, mixed $id, array $proposal, Closure $finish): Response
    {
        $challenge = bin2hex(random_bytes(24));
        $key = self::key($request, $challenge);
        $prompt = $proposal['inputRequests']['approval'];
        if (self::version($request) === '2025-06-18') {
            unset($prompt['params']['mode']);
        }

        return response()->stream(function () use ($request, $id, $key, $challenge, $prompt, $finish) {
            $send = static function (array $event): void {
                echo "event: message\ndata: ".json_encode($event, JSON_THROW_ON_ERROR)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            Cache::put($key, true, 65);
            try {
                $send(['jsonrpc' => '2.0', 'id' => $challenge] + $prompt);
                $end = microtime(true) + 60;
                do {
                    $answer = Cache::get($key.':answer');
                    if ($answer !== null || connection_aborted()) {
                        break;
                    }
                    usleep(300000);
                } while (microtime(true) < $end);
                $token = $request->attributes->get('ai_connector_access_token')->fresh(['connector']);
                if (! $token?->isUsable()) {
                    throw new \DomainException('La autorización caducó durante la confirmación.');
                }
                $request->attributes->set('ai_connector_access_token', $token);
                $result = $finish($token->connector, connection_aborted() ? ['action' => 'cancel'] : ($answer ?? ['action' => 'cancel']));
                $send(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
            } catch (\Throwable) {
                $send(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32603, 'message' => 'No se pudo confirmar la operación. Revisa la auditoría antes de repetirla.']]);
            } finally {
                Cache::forget($key);
                Cache::forget($key.':answer');
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no']);
    }
}
