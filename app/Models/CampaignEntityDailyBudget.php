<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignEntityDailyBudget extends Model
{
    protected $fillable = [
        'customer_id', 'platform', 'account_id', 'campaign_id', 'entity_type',
        'entity_id', 'entity_name', 'budget_month', 'amount', 'currency_code',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'budget_month' => 'date',
        'amount' => 'decimal:2',
    ];
}
