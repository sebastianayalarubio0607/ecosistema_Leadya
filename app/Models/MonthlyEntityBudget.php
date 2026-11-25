<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class MonthlyEntityBudget extends Model
{
    protected $fillable = [
        'customer_id', 'platform', 'budget_month', 'account_id', 'campaign_id',
        'group_id', 'entity_type', 'entity_id', 'amount_cents',
    ];

    protected $casts = ['amount_cents' => 'integer'];

    public static function storageReady(): bool
    {
        return Schema::hasTable('monthly_entity_budgets');
    }

    public function scopeForMonth(Builder $query, int $customerId, string $platform, string $date): Builder
    {
        return $query->where('customer_id', $customerId)->where('platform', $platform)->where('budget_month', $date);
    }
}
