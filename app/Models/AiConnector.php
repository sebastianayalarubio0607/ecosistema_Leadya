<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConnector extends Model
{
    use \App\Models\Concerns\ScopesToAssignedCustomers;
    public const TOOL_SNAPSHOT = 'get_general_leads_snapshot';
    public const TOOL_SUMMARY = 'get_general_leads_summary';
    public const TOOL_BREAKDOWNS = 'get_general_leads_breakdowns';
    public const TOOL_FUNNELS = 'get_general_leads_funnels';
    public const TOOL_FILTER_OPTIONS = 'get_general_leads_filter_options';
    public const TOOL_COSTS = 'get_general_leads_costs';
    public const TOOL_AD_METRICS = 'get_general_leads_ad_metrics';
    public const TOOL_META_DELIVERIES = 'get_meta_conversion_deliveries';
    public const TOOL_GOOGLE_DELIVERIES = 'get_google_ads_conversion_deliveries';

    public const DELIVERY_PERMISSIONS = [
        self::TOOL_META_DELIVERIES => 'leadsya.conectores_ia.consultar_envios_meta',
        self::TOOL_GOOGLE_DELIVERIES => 'leadsya.conectores_ia.consultar_envios_google_ads',
    ];

    public const AVAILABLE_TOOLS = [
        self::TOOL_SNAPSHOT => 'Snapshot agregado',
        self::TOOL_SUMMARY => 'Resumen agregado',
        self::TOOL_BREAKDOWNS => 'Desgloses agregados',
        self::TOOL_FUNNELS => 'Funnels agregados',
        self::TOOL_FILTER_OPTIONS => 'Opciones de filtros',
        self::TOOL_COSTS => 'Costos agregados',
        self::TOOL_AD_METRICS => 'Metricas de pauta agregadas',
        self::TOOL_META_DELIVERIES => 'Consultar envíos y registros de conversiones de Meta Ads',
        self::TOOL_GOOGLE_DELIVERIES => 'Consultar envíos y registros de conversiones de Google Ads',
    ];

    public const AD_TOOLS = [
        self::TOOL_COSTS,
        self::TOOL_AD_METRICS,
    ];

    protected $fillable = [
        'name',
        'client_id',
        'client_secret_encrypted',
        'client_secret_hash',
        'client_secret_last_four',
        'customer_id',
        'created_by',
        'is_active',
        'allow_ad_metrics',
        'allowed_tools',
        'delivery_all_customers',
        'platform_bindings',
        'allowed_origins',
        'max_requests_per_minute',
        'max_requests_per_day',
        'min_request_interval_seconds',
        'max_date_range_days',
        'cache_ttl_seconds',
        'access_token_ttl_minutes',
        'notes',
        'last_used_at',
        'last_rotated_at',
    ];

    protected $casts = [
        'client_secret_encrypted' => 'encrypted',
        'is_active' => 'boolean',
        'allow_ad_metrics' => 'boolean',
        'allowed_tools' => 'array',
        'delivery_all_customers' => 'boolean',
        'platform_bindings' => 'array',
        'allowed_origins' => 'array',
        'last_used_at' => 'datetime',
        'last_rotated_at' => 'datetime',
    ];

    protected $hidden = [
        'client_secret_encrypted',
        'client_secret_hash',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(AiConnectorAccessToken::class);
    }

    public function queryLogs(): HasMany
    {
        return $this->hasMany(AiConnectorQueryLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function defaultTools(): array
    {
        return [
            self::TOOL_SNAPSHOT,
            self::TOOL_SUMMARY,
            self::TOOL_BREAKDOWNS,
            self::TOOL_FUNNELS,
            self::TOOL_FILTER_OPTIONS,
        ];
    }

    public function allowedToolNames(): array
    {
        $tools = $this->allowed_tools ?? self::defaultTools();

        return collect($tools)
            ->filter(fn ($tool) => array_key_exists($tool, self::AVAILABLE_TOOLS))
            ->filter(fn ($tool) => ! isset(self::DELIVERY_PERMISSIONS[$tool]) || $this->deliveryCustomerGrant() !== null)
            ->filter(fn ($tool) => $this->allow_ad_metrics || ! in_array($tool, self::AD_TOOLS, true))
            ->unique()
            ->values()
            ->all();
    }

    public function allowsTool(string $tool): bool
    {
        return in_array($tool, $this->allowedToolNames(), true);
    }

    // Zero represents an explicit "Todos los clientes" grant. A deleted customer leaves no grant.
    public function deliveryCustomerGrant(): ?int
    {
        return $this->customer_id !== null ? (int) $this->customer_id : ($this->delivery_all_customers ? 0 : null);
    }

    public function maskedClientSecret(): string
    {
        return '••••••••••••'.$this->client_secret_last_four;
    }
}
