<?php

namespace App\Http\Services\AiConnectors;

use App\Models\AiConnector;
use Illuminate\Support\Facades\Cache;

class PlatformAccessDenied extends \DomainException
{
    public static function key(AiConnector $connector, string $tool, string $account): string
    {
        $platform = PlatformTools::platform($tool);
        $credential = $connector->platform_bindings[$platform]['credential_id'] ?? 0;

        return "ai-mcp:denied:{$connector->id}:{$platform}:{$credential}:{$account}:{$tool}";
    }

    public function record(AiConnector $connector, string $tool, string $account): void
    {
        Cache::put(self::key($connector, $tool, $account), $this->getMessage(), now()->addHour());
    }
}
