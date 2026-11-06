<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetaAd extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_customers', function ($query): void {
            $user = \Illuminate\Support\Facades\Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }
            $ids = \Illuminate\Support\Facades\DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $query->whereHas('adSet.campaign.account.customers', fn ($customers) => $customers->whereIn('customers.id', $ids));
        });
    }

    protected $fillable = ['meta_ad_set_id', 'meta_ad_id', 'name', 'status'];

    public function adSet(): BelongsTo
    {
        return $this->belongsTo(MetaAdSet::class, 'meta_ad_set_id');
    }

    public function insights(): HasMany
    {
        return $this->hasMany(MetaAdInsight::class, 'meta_ad_id');
    }

    public function leads()
    {
        return $this->hasMany(Lead::class, 'meta_ad_id');
    }
}
