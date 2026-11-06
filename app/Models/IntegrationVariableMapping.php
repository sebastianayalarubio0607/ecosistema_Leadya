<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationVariableMapping extends Model
{
    use \App\Models\Concerns\ScopesThroughCustomerRelation;

    protected const CUSTOMER_SCOPE_RELATION = 'integration';
    use HasFactory;

    protected $fillable = [
        'integration_id',
        'target_variable',
        'lead_field',
        'expected_value',
        'mapped_value',
        'order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'order' => 'integer',
    ];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }
}
