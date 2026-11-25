<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignOperatingSchedule extends Model
{
    protected $fillable = [
        'customer_id', 'platform', 'account_id', 'campaign_id', 'campaign_name',
        'budget_month', 'weekdays', 'created_by', 'updated_by',
        'start_date', 'end_date', 'allocation_percent', 'group_allocations',
    ];

    protected $casts = [
        'budget_month' => 'date',
        'weekdays' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'allocation_percent' => 'decimal:2',
        'group_allocations' => 'array',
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
}
