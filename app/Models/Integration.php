<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Integration extends Model
{
    use HasFactory;
    use \App\Models\Concerns\ScopesToAssignedCustomers;

    protected $casts = [
        'status' => 'boolean',
        'priority' => 'integer',
        'token_expires_at' => 'datetime',
        'disable_integration_id_crm_prefix' => 'boolean',
        'omit_empty_payload_fields' => 'boolean',
    ];

    protected $fillable = [
        'name',
        'description',
        'integrationtype_id',
        'customer_id',
        'url',
        'urldestino',
        'tokent',
        'location_id',
        'gohighlevel_return_mode',
        'hubspot_return_mode',
        'hubspot_pipeline_id',
        'status',
        'priority',
        'crm_Id_phone',
        'crm_Id_service',
        'crm_Id_fuente',
        'crm_Id_email',
        'disable_integration_id_crm_prefix',
        'crm_id_prefix',
        'public_key',
        'client_id',
        'client_secret',
        'refresh_token',
        'api_domain',
        'scope',
        'token_type',
        'expires_in',
        'token_expires_at',
        'code',
        'territory_id',
        'owner_id',
        'city',
        'lead_source_id',
        'custom_field',
        'url_credenciales',
        'username',
        'password',
        'body',
        'body_oportunidad',
        'omit_empty_payload_fields',
        'url_consulta_lead',
        'url_negocio',
        'url_creacionlead',
        'dealname',
        'dealstage',
        'kommo_pipeline_default_pipeline_id',
        'kommo_pipeline_default_pipeline_name',
        'kommo_pipeline_default_status_id',
        'kommo_pipeline_default_status_name',
    ];

    public function crmIdPrefix(): string
    {
        $manualPrefix = trim((string) $this->crm_id_prefix);

        if ($this->disable_integration_id_crm_prefix && $manualPrefix !== '') {
            return $manualPrefix;
        }

        return (string) $this->id;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function gohighlevelOpportunitySyncRuns(): HasMany
    {
        return $this->hasMany(GohighlevelOpportunitySyncRun::class);
    }

    public function hubspotOpportunitySyncRuns(): HasMany
    {
        return $this->hasMany(HubspotOpportunitySyncRun::class);
    }

    public function pipelines(): HasMany
    {
        return $this->hasMany(Pipeline::class);
    }

    public function integrationtype(): BelongsTo
    {
        return $this->belongsTo(Integrationtype::class, 'integrationtype_id');
    }

    public function leadIntegrations(): HasMany
    {
        return $this->hasMany(LeadIntegration::class);
    }

    public function mondayBoards(): HasMany
    {
        return $this->hasMany(MondayBoard::class);
    }

    public function kommoPipelineConditions(): HasMany
    {
        return $this->hasMany(KommoPipelineCondition::class);
    }

    public function atomWebhooks(): HasMany
    {
        return $this->hasMany(AtomWebhook::class);
    }

    public function atomConditions(): HasMany
    {
        return $this->hasMany(AtomCondition::class);
    }

    public function letyWebhooks(): HasMany
    {
        return $this->hasMany(LetyWebhook::class);
    }

    public function letyConditions(): HasMany
    {
        return $this->hasMany(LetyCondition::class);
    }

    public function freshworksVariableMappings(): HasMany
    {
        return $this->hasMany(FreshworksVariableMapping::class);
    }

    public function variableMappings(): HasMany
    {
        return $this->hasMany(IntegrationVariableMapping::class);
    }

    public function variables(): HasMany
    {
        return $this->hasMany(IntegrationVariable::class);
    }

    public function variableConditions(): HasMany
    {
        return $this->hasMany(IntegrationVariableCondition::class);
    }
}
