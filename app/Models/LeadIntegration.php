<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeadIntegration extends Model
{
    use HasFactory;
    use \App\Models\Concerns\ScopesThroughCustomerRelation;

    protected const CUSTOMER_SCOPE_RELATION = 'lead';

    protected $fillable = [
        'lead_id',
        'integration_id',
        'answer',
        'answer_code',
        'status',
        'is_reprocessed',
        'reprocess_count',
        'last_reprocessed_at',
        'reprocessed_by',
    ];

    protected $casts = [
        'is_reprocessed' => 'boolean',
        'reprocess_count' => 'integer',
        'last_reprocessed_at' => 'datetime',
    ];

    // Relaciones
    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function integration()
    {
        return $this->belongsTo(Integration::class);
    }
}
