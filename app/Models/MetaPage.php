<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetaPage extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_customers', function ($query): void {
            $user = \Illuminate\Support\Facades\Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }
            $ids = \Illuminate\Support\Facades\DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $query->where(fn ($builder) => $builder->whereIn('customer_id', $ids)
                ->orWhereExists(fn ($pivot) => $pivot->selectRaw('1')->from('customer_meta_page')->whereColumn('customer_meta_page.meta_page_id', 'meta_pages.id')->whereIn('customer_meta_page.customer_id', $ids)));
        });
    }

    protected $fillable = [
        'customer_id',
        'meta_page_id',
        'name',
        'page_access_token',
        'status',
        'last_synced_at',
        'last_token_refresh_at',
        'last_error',
        'leadgen',
        'is_leadgen_subscribed',
        'subscription_checked_at',
        'subscription_updated_at',
        'subscription_last_error',
        'estado_meta',
        'estado_meta_nombre',
        'estado_meta_checked_at',
        'estado_meta_payload',
        'estado_meta_last_error',
    ];

    protected $casts = [
        'status' => 'boolean',
        'leadgen' => 'array',
        'is_leadgen_subscribed' => 'boolean',
        'last_synced_at' => 'datetime',
        'last_token_refresh_at' => 'datetime',
        'subscription_checked_at' => 'datetime',
        'subscription_updated_at' => 'datetime',
        'estado_meta_checked_at' => 'datetime',
        'estado_meta_payload' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Clientes vinculados a esta página; customer() conserva la relación singular anterior. */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_meta_page')->withTimestamps();
    }

    public function forms(): HasMany
    {
        return $this->hasMany(MetaForm::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(MetaPageStatusHistory::class);
    }
}
