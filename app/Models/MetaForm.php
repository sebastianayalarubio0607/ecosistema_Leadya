<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetaForm extends Model
{
    use \App\Models\Concerns\ScopesToAssignedCustomers;
    protected $fillable = [
        'meta_page_id',
        'customer_id',
        'meta_form_id',
        'name',
        'locale',
        'status',
        'meta_status',
        'raw_payload',
        'last_synced_at',
        'last_error',
    ];

    protected $casts = [
        'status' => 'boolean',
        'raw_payload' => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(MetaPage::class, 'meta_page_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Prioriza el dueño asignado y hereda el único cliente de la página cuando no hay ambigüedad. */
    public function resolveCustomerId(): ?int
    {
        $page = $this->page;

        if (! $page) {
            return null;
        }

        $customers = $page->relationLoaded('customers')
            ? $page->customers
            : $page->customers()->get(['customers.id']);

        if ($this->customer_id && $customers->contains('id', (int) $this->customer_id)) {
            return (int) $this->customer_id;
        }

        return $customers->count() === 1 ? (int) $customers->first()->id : null;
    }

    /** Devuelve el cliente resuelto para mostrarlo sin cambiar la asignación guardada. */
    public function resolvedCustomer(): ?Customer
    {
        $customerId = $this->resolveCustomerId();

        if (! $customerId) {
            return null;
        }

        if ($this->relationLoaded('customer') && (int) $this->customer?->id === $customerId) {
            return $this->customer;
        }

        return $this->customer()->find($customerId);
    }

    public function fieldMappings(): HasMany
    {
        return $this->hasMany(MetaFormFieldMapping::class);
    }
}
