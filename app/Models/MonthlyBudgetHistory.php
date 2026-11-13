<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyBudgetHistory extends Model
{
    protected $fillable = ['monthly_budget_id', 'user_id', 'action', 'old_values', 'new_values'];
    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];
    public function budget(): BelongsTo { return $this->belongsTo(MonthlyBudget::class, 'monthly_budget_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
