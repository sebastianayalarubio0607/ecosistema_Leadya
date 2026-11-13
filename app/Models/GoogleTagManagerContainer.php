<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GoogleTagManagerContainer extends Model
{
    protected $fillable = [
        'google_container_id', 'google_account_id', 'display_name',
        'public_container_id', 'domains', 'usage_context', 'last_seen_at',
    ];

    protected $casts = ['domains' => 'array', 'last_seen_at' => 'datetime'];

    protected static function booted(): void
    {
        static::addGlobalScope('assigned_customers', function ($query): void {
            $user = Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }

            $customerIds = DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $query->whereHas('customers', fn ($customers) => $customers->whereIn('customers.id', $customerIds));
        });
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(
            Customer::class,
            'customer_google_tag_manager_container',
            'google_tag_manager_container_id',
            'customer_id'
        )->withTimestamps();
    }
}
