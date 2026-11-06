<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationVariable extends Model
{
    use HasFactory;
    use \App\Models\Concerns\ScopesThroughCustomerRelation;

    protected const CUSTOMER_SCOPE_RELATION = 'integration';

    protected $fillable = [
        'integration_id',
        'name',
        'value',
        'type',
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
