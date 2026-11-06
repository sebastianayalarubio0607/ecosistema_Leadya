<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadFunnelHistory extends Model
{
    use \App\Models\Concerns\ScopesThroughCustomerRelation;

    protected const CUSTOMER_SCOPE_RELATION = 'lead';
    protected $table = 'lead_funnel_histories';

    protected $fillable = [
        'lead_id',
        'funnel_id',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function funnel(): BelongsTo
    {
        return $this->belongsTo(Funnel::class);
    }
}
