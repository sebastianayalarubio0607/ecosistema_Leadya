<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyBudgetDistribution extends Model
{
    protected $fillable = ['customer_id', 'budget_month', 'total_amount', 'currency_code', 'excluded_platforms', 'schedule'];

    protected $casts = ['total_amount' => 'decimal:2', 'excluded_platforms' => 'array', 'schedule' => 'array'];
}
