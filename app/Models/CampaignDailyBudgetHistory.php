<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignDailyBudgetHistory extends Model
{
    protected $fillable = [
        'campaign_daily_budget_id',
        'user_id',
        'action',
        'old_amount',
        'new_amount',
    ];

    protected $casts = [
        'old_amount' => 'decimal:2',
        'new_amount' => 'decimal:2',
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(CampaignDailyBudget::class, 'campaign_daily_budget_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
