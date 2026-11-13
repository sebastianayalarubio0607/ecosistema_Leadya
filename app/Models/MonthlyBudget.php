<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonthlyBudget extends Model
{
    protected $fillable = ['customer_id', 'platform', 'budget_month', 'amount', 'currency_code', 'created_by', 'updated_by'];

    protected $casts = ['budget_month' => 'date', 'amount' => 'decimal:2'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function updater(): BelongsTo { return $this->belongsTo(User::class, 'updated_by'); }
    public function histories(): HasMany { return $this->hasMany(MonthlyBudgetHistory::class)->latest(); }
}
