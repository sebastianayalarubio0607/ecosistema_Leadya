<?php

namespace App\Models;

use App\Http\Services\AiConnectors\AiConnectorCredentialService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiConnectorAccessToken extends Model
{
    protected $fillable = [
        'ai_connector_id',
        'delivery_customer_id',
        'delivery_user_id',
        'access_token_encrypted',
        'access_token_hash',
        'refresh_token_encrypted',
        'refresh_token_hash',
        'scopes',
        'resource',
        'expires_at',
        'refresh_token_expires_at',
        'refresh_token_revoked_at',
        'last_used_at',
        'revoked_at',
    ];

    protected $casts = [
        'access_token_encrypted' => 'encrypted',
        'refresh_token_encrypted' => 'encrypted',
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'refresh_token_expires_at' => 'datetime',
        'refresh_token_revoked_at' => 'datetime',
        'last_used_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = [
        'access_token_encrypted',
        'access_token_hash',
        'refresh_token_encrypted',
        'refresh_token_hash',
    ];

    public function connector(): BelongsTo
    {
        return $this->belongsTo(AiConnector::class, 'ai_connector_id');
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture()
            && (bool) $this->connector?->is_active;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?: [], true);
    }

    public function deliveryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_user_id');
    }

    public function allowsDelivery(AiConnector $connector, string $tool): bool
    {
        if (! $connector->allowsTool($tool) || ! $this->hasScope(AiConnectorCredentialService::DELIVERY_SCOPES[$tool])
            || $this->delivery_customer_id === null || (int) $this->delivery_customer_id !== $connector->deliveryCustomerGrant()) {
            return false;
        }
        if ($this->delivery_user_id === null) {
            return true;
        }
        $user = $this->deliveryUser;
        return $user && $user->estado_suscripcion && $user->estado_logueo === 'activo'
            && ($user->isSuperAdmin() || ($user->hasPermission(AiConnector::DELIVERY_PERMISSIONS[$tool])
                && $user->customers()->whereKey($connector->customer_id)->exists()));
    }

    public function refreshTokenIsUsable(): bool
    {
        return $this->refresh_token_revoked_at === null
            && $this->refresh_token_expires_at !== null
            && $this->refresh_token_expires_at->isFuture()
            && (bool) $this->connector?->is_active;
    }
}
