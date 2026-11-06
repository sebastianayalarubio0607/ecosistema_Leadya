<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetaAdSet extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_customers', function ($query): void {
            $user = \Illuminate\Support\Facades\Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }
            $ids = \Illuminate\Support\Facades\DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $query->whereHas('campaign.account.customers', fn ($customers) => $customers->whereIn('customers.id', $ids));
        });
    }

    protected $fillable = [
        'meta_campaign_id',
        'meta_ad_set_id',
        'name',
        'optimization_goal',
        'attribution_setting',
        'status',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MetaCampaign::class, 'meta_campaign_id');
    }

    public function ads(): HasMany
    {
        return $this->hasMany(MetaAd::class, 'meta_ad_set_id');
    }
}
