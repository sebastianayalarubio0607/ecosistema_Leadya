<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetaCampaign extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_customers', function ($query): void {
            $user = \Illuminate\Support\Facades\Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }
            $ids = \Illuminate\Support\Facades\DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $query->whereHas('account.customers', fn ($customers) => $customers->whereIn('customers.id', $ids));
        });
    }

    protected $fillable = [
        'meta_ad_account_id',
        'meta_campaign_id',
        'name',
        'objective',
        'buying_type',
        'status',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(MetaAdAccount::class, 'meta_ad_account_id');
    }

    public function adSets(): HasMany
    {
        return $this->hasMany(MetaAdSet::class, 'meta_campaign_id');
    }
}
