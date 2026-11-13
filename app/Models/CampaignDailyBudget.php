<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignDailyBudget extends Model
{
    protected $fillable = [
        'customer_id',
        'platform',
        'account_id',
        'campaign_id',
        'campaign_name',
        'currency_code',
        'budget_month',
        'amount',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'budget_month' => 'date',
        'amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function histories(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CampaignDailyBudgetHistory::class)->latest();
    }
}
