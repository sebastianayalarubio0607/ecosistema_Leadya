<?php

namespace App\Http\Services\Integration;

use App\Http\Services\Integration\Concerns\ResolvesIntegrationVariableMappings;
use App\Http\Services\Lead\LeadCrmStateProgressionService;
use App\Models\CrmState;
use App\Models\Integration;
use App\Models\Lead;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class HubspotIntegrationService
{
    use ResolvesIntegrationVariableMappings;

    public function sendToHubspot(Lead $lead, Integration $integration)
    {
        $token = trim((string) $integration->tokent);
        if ($token === '') {
            throw new RuntimeException('No existe access_token configurado para HubSpot.');
        }

        $baseUrl = $this->hubspotBaseUrl($integration);
        $searchUrl = $baseUrl . '/crm/v3/objects/contacts/search';
        $createLeadUrl = $baseUrl . '/crm/v3/objects/contacts';
        $dealUrl = $baseUrl . '/crm/v3/objects/deals';

        $this->validateHubspotUrls($searchUrl, $createLeadUrl, $dealUrl);

        Log::info('HUBSPOT URLS', [
            'searchUrl' => $searchUrl,
            'createUrl' => $createLeadUrl,
            'dealUrl' => $dealUrl,
        ]);

        $contactId = $this->findContactIdByEmail($lead, $integration, $token, $searchUrl);

        if ($contactId === null) {
            $response = $this->createContact($lead, $integration, $token, $createLeadUrl);
            if (!$response->successful()) {
                return $response;
            }

            $contactId = $response->json('id')
                ?? $response->json('vid')
                ?? $response->json('contact.id')
                ?? null;

            if ($contactId === null) {
                throw new RuntimeException('HubSpot creo el contacto pero no devolvio id. Body: ' . $response->body());
            }
        } else {
            $updateResponse = $this->updateContact($lead, $integration, $token, $createLeadUrl . '/' . $contactId);
            if ($updateResponse !== null && !$updateResponse->successful()) {
                return $updateResponse;
            }
        }

        $this->storeCrmId($lead, $integration, $contactId);

        $dealPayload = $this->buildDealPayload($lead, $integration, $contactId);

        Log::info('HUBSPOT DEAL URL', ['url' => $dealUrl]);
        Log::info('HUBSPOT DEAL PAYLOAD JSON', [
            'json' => json_encode($dealPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'request_step' => 'create_deal',
        ]);

        $response = Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->post($dealUrl, $dealPayload);

        Log::info('HUBSPOT DEAL RESPONSE', [
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        if ($response->successful()) {
            $dealId = $response->json('id')
                ?? $response->json('dealId')
                ?? $response->json('deal.id');

            if ($dealId === null) {
                throw new RuntimeException('HubSpot creo el negocio pero no devolvio id. Body: ' . $response->body());
            }

            $this->storeCrmOpportunity($lead, $integration, (string) $dealId);
            $this->storeCrmState(
                $lead,
                $integration,
                (string) data_get($dealPayload, 'properties.dealstage')
            );
        }

        return $response;
    }

    private function findContactIdByEmail(Lead $lead, Integration $integration, string $token, string $url): ?string
    {
        $email = trim((string) $lead->email);
        if ($email === '') {
            throw new RuntimeException('Se necesita el correo del lead para identificar el contacto en HubSpot.');
        }

        $payload = [
            'filterGroups' => [['filters' => [[
                'propertyName' => 'email',
                'operator' => 'EQ',
                'value' => $email,
            ]]]],
            'properties' => ['email'],
            'limit' => 1,
        ];

        Log::info('HUBSPOT SEARCH URL', ['url' => $url]);
        Log::info('HUBSPOT SEARCH PAYLOAD JSON', [
            'json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'crm_id_local' => $lead->crm_id,
            'crm_id_hubspot_clean' => $this->extractHubspotIdFromCrmId($lead, $integration),
            'request_step' => 'search_contact',
        ]);

        $response = Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->post($url, $payload);

        Log::info('HUBSPOT SEARCH RESPONSE', [
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        if (!$response->successful()) {
            throw new RuntimeException('No se pudo consultar contacto en HubSpot: ' . $response->body());
        }

        $results = $response->json('results');
        if ($results === []) {
            return null;
        }

        $contactId = data_get($results, '0.id');
        $matchedEmail = (string) data_get($results, '0.properties.email');
        if (blank($contactId) || strcasecmp($matchedEmail, $email) !== 0) {
            throw new RuntimeException('HubSpot no devolvió un contacto identificable con el correo solicitado.');
        }

        return (string) $contactId;
    }

    private function createContact(Lead $lead, Integration $integration, string $token, string $url)
    {
        $payload = $this->buildContactPayload($lead, $integration);

        Log::info('HUBSPOT CREATE CONTACT URL', ['url' => $url]);
        Log::info('HUBSPOT CREATE CONTACT PAYLOAD JSON', [
            'json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'request_step' => 'create_contact',
        ]);

        $response = Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->post($url, $payload);

        Log::info('HUBSPOT CREATE CONTACT RESPONSE', [
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return $response;
    }

    private function updateContact(Lead $lead, Integration $integration, string $token, string $url): ?Response
    {
        $payload = $this->buildContactPayload($lead, $integration);
        $properties = $payload['properties'] ?? null;
        if (!is_array($properties)) {
            throw new RuntimeException('El Body contacto debe incluir el objeto properties para actualizar en HubSpot.');
        }

        unset($properties['email']);
        $properties = array_filter($properties, 'filled');
        if ($properties === []) {
            return null;
        }

        $response = Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->patch($url, ['properties' => $properties]);

        Log::info('HUBSPOT UPDATE CONTACT RESPONSE', [
            'lead_id' => $lead->id,
            'request_step' => 'update_contact',
            'properties' => array_keys($properties),
            'status' => $response->status(),
        ]);

        return $response;
    }

    private function buildContactPayload(Lead $lead, Integration $integration): array
    {
        $template = trim((string) $integration->body);
        if ($template === '') {
            throw new RuntimeException('El campo body de HubSpot debe estar configurado.');
        }

        $decoded = $this->decodeBodyTemplate($template);
        if (!is_array($decoded)) {
            throw new RuntimeException('El campo body de HubSpot debe ser un JSON valido.');
        }

        return $this->resolveBodyPlaceholders($decoded, $lead, $integration);
    }

    private function buildDealPayload(Lead $lead, Integration $integration, string $contactId): array
    {
        $hubspotContactId = $this->extractHubspotIdFromCrmId($lead, $integration) ?? $contactId;

        $template = trim((string) $integration->body_oportunidad);
        if ($template === '') {
            throw new RuntimeException('El campo body_oportunidad de HubSpot debe estar configurado.');
        }

        $decoded = $this->decodeBodyTemplate($template);
        if (!is_array($decoded)) {
            throw new RuntimeException('El campo body_oportunidad de HubSpot debe ser un JSON valido.');
        }

        $payload = $this->resolveBodyPlaceholders($decoded, $lead, $integration);
        $properties = $payload['properties'] ?? null;

        if (!is_array($properties) || blank($properties['dealname'] ?? null) || blank($properties['dealstage'] ?? null)) {
            throw new RuntimeException('body_oportunidad debe incluir properties.dealname y properties.dealstage.');
        }

        return $this->addContactAssociation($payload, $hubspotContactId);
    }

    private function addContactAssociation(array $payload, string $contactId): array
    {
        $payload['associations'] = is_array($payload['associations'] ?? null) ? $payload['associations'] : [];

        foreach ($payload['associations'] as $association) {
            if ((string) data_get($association, 'to.id') === (string) $contactId) {
                return $payload;
            }
        }

        $payload['associations'][] = [
            'to' => [
                'id' => $this->normalizeIntegerLike($contactId),
            ],
            'types' => [[
                'associationCategory' => 'HUBSPOT_DEFINED',
                'associationTypeId' => 3,
            ]],
        ];

        return $payload;
    }

    private function storeCrmId(Lead $lead, Integration $integration, string $contactId): void
    {
        $lead->crm_id = $integration->crmIdPrefix() . '-' . $contactId;
        $lead->save();

        Log::info('LEAD UPDATED crm_id', [
            'local_lead_id' => $lead->id,
            'crm_id' => $lead->crm_id,
            'hubspot_contact_id' => $contactId,
        ]);
    }

    private function storeCrmOpportunity(Lead $lead, Integration $integration, string $dealId): void
    {
        $lead->crm_id_oportunidad = $integration->crmIdPrefix() . '-' . $dealId;
        $lead->save();

        Log::info('LEAD UPDATED crm_id_oportunidad', [
            'local_lead_id' => $lead->id,
            'crm_id_oportunidad' => $lead->crm_id_oportunidad,
            'hubspot_deal_id' => $dealId,
        ]);
    }

    private function storeCrmState(Lead $lead, Integration $integration, string $dealStage): void
    {
        if ($dealStage === '') {
            return;
        }

        $crmState = $integration->crmIdPrefix() . '-' . $dealStage;

        if (!CrmState::query()->whereKey($crmState)->exists()) {
            Log::warning('HUBSPOT INITIAL CRM STATE NOT SYNCED', [
                'lead_id' => $lead->id,
                'integration_id' => $integration->id,
                'crm_state' => $crmState,
            ]);

            return;
        }

        app(LeadCrmStateProgressionService::class)->transition($lead, $crmState);
    }

    private function extractHubspotIdFromCrmId(Lead $lead, Integration $integration): ?string
    {
        $crmId = trim((string) $lead->crm_id);
        if ($crmId === '') {
            return null;
        }

        $prefixes = array_unique([
            $integration->crmIdPrefix(),
            (string) $integration->id,
        ]);

        foreach ($prefixes as $prefix) {
            $prefix = trim((string) $prefix);
            if ($prefix !== '' && str_starts_with($crmId, $prefix . '-')) {
                return substr($crmId, strlen($prefix) + 1);
            }
        }

        return $crmId;
    }

    private function validateHubspotUrls(string $searchUrl, string $createLeadUrl, string $dealUrl): void
    {
        if ($searchUrl === $dealUrl) {
            throw new RuntimeException('url_consulta_lead no puede usar la misma URL de negocios de HubSpot.');
        }

        if ($createLeadUrl === $searchUrl) {
            throw new RuntimeException('url_creacionlead no puede apuntar al endpoint de search de HubSpot.');
        }

        if (str_contains(strtolower($searchUrl), '/deals')) {
            throw new RuntimeException('url_consulta_lead no debe apuntar al endpoint de deals de HubSpot.');
        }

        if (str_contains(strtolower($createLeadUrl), '/search')) {
            throw new RuntimeException('url_creacionlead no debe apuntar al endpoint de search de HubSpot.');
        }
    }

    private function hubspotBaseUrl(Integration $integration): string
    {
        $parts = parse_url(trim((string) $integration->url));

        if (!isset($parts['scheme'], $parts['host'])) {
            throw new RuntimeException('No existe URL base configurada para HubSpot.');
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function decodeBodyTemplate(string $template): ?array
    {
        $normalized = $this->replaceBodyPlaceholdersWithTokens($template);

        $decoded = json_decode($normalized, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function replaceBodyPlaceholdersWithTokens(string $value): string
    {
        $quotedPattern = '/"(\s*\{\{\s*([^}]+?)\s*\}\}\s*)"/';
        $inlinePattern = '/\{\{\s*([^}]+?)\s*\}\}/';

        $value = preg_replace_callback($quotedPattern, function ($matches) {
            $path = $this->normalizePlaceholderPath($matches[2]);

            return $path === null
                ? $this->integrationVariableJsonToken($matches[2], $matches[0])
                : json_encode($this->placeholderToken($path), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $value);

        return preg_replace_callback($inlinePattern, function ($matches) {
            $path = $this->normalizePlaceholderPath($matches[1]);

            return $path === null
                ? $this->integrationVariableJsonToken($matches[1], $matches[0])
                : json_encode($this->placeholderToken($path), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $value);
    }

    private function resolveBodyPlaceholders(array $payload, Lead $lead, Integration $integration): array
    {
        return $this->replacePlaceholders($payload, [], $lead, $integration, $this->integrationVariableMappings($integration));
    }

    private function replacePlaceholders($value, array $replacements, ?Lead $lead = null, ?Integration $integration = null, $mappings = null, ?string $targetVariable = null)
    {
        if (is_array($value)) {
            $result = [];

            foreach ($value as $key => $item) {
                $resolved = $this->replacePlaceholders($item, $replacements, $lead, $integration, $mappings ?? collect(), (string) $key);

                if ($resolved === null || $resolved === '') {
                    continue;
                }

                $result[$key] = $resolved;
            }

            return $result;
        }

        if (is_string($value)) {
            if ($lead && $integration) {
                if ($this->isIntegrationVariableToken($value)) {
                    return $this->resolveIntegrationVariableTokenValue($value, $lead, $integration, 'HUBSPOT');
                }
            }

            if ($lead && preg_match('/^__hubspot_lead_field__:(.+)$/', $value, $matches)) {
                $leadValue = data_get($lead, $matches[1]);

                if ($integration) {
                    return $this->resolveMappedIntegrationValue($mappings ?? collect(), $targetVariable, $matches[1], $leadValue, $leadValue, 'HUBSPOT');
                }

                return $leadValue;
            }

            return strtr($value, $replacements);
        }

        return $value;
    }

    private function renderTemplateString(string $value, Lead $lead, ?Integration $integration = null, ?string $targetVariable = null): string
    {
        $mappings = $integration ? $this->integrationVariableMappings($integration) : collect();

        return (string) preg_replace_callback('/\{\{\s*([^}]+?)\s*\}\}/', function ($matches) use ($lead, $integration, $mappings, $targetVariable) {
            $path = $this->normalizePlaceholderPath($matches[1]);

            if ($path === null) {
                return $matches[0];
            }

            $resolved = data_get($lead, $path);

            if ($integration) {
                $resolved = $this->resolveMappedIntegrationValue($mappings, $targetVariable, $path, $resolved, $resolved, 'HUBSPOT');
            }

            return $resolved === null ? '' : (string) $resolved;
        }, $value);
    }

    private function placeholderToken(string $field): string
    {
        return '__hubspot_lead_field__:' . $field;
    }

    private function integrationVariableJsonToken(string $expression, string $fallback): string
    {
        $name = $this->normalizeIntegrationVariableExpression($expression);

        return $name === null
            ? $fallback
            : json_encode($this->integrationVariableToken($name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function normalizePlaceholderPath(string $expression): ?string
    {
        $expression = trim($expression);

        if (!preg_match('/^\$?lead(?:(?:->|\.)[A-Za-z_][A-Za-z0-9_]*)+$/', $expression)) {
            return null;
        }

        $path = preg_replace('/^\$?lead(?:->|\.)/', '', $expression);
        $path = str_replace('->', '.', (string) $path);
        $path = trim((string) $path, '.');

        if (str_starts_with($path, 'campaign_origin.')) {
            $path = 'campaignOrigin.' . substr($path, strlen('campaign_origin.'));
        }

        return $path !== '' ? $path : null;
    }

    private function normalizeIntegerLike($value)
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }

        return $value;
    }
}
