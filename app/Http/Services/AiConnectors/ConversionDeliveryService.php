<?php

namespace App\Http\Services\AiConnectors;

use App\Models\AiConnector;
use App\Models\AiConnectorAccessToken;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ConversionDeliveryService
{
    // The sender stored these omissions as unsuccessful jobs, without a separate status.
    private const OMITTED = [
        'No hay credenciales activas de Google Ads.',
        'El customer no tiene id_Gads configurado.',
        'El CrmState no tiene habilitado el envio a Google Ads.',
        'El lead no tiene gclid, gbraid o wbraid.',
        'La conversion action configurada no es UPLOAD_CLICKS habilitada.',
    ];

    private const LOCAL_ERRORS = [
        'Faltan credenciales de Meta (pixel/dataset o access token).',
        'El CRM State capturado para la conversión ya no existe.',
        'Faltan datos requeridos para conversiones WhatsApp (whatsapp_business_account_id o ctwa_clid).',
        'El lead de Formulario Instantáneo no tiene meta_lead_id.',
        'Lead no encontrado.', 'El lead no tiene customer asociado.',
        'No existe CrmState configurable para el lead.',
    ];

    private const GOOGLE_ERRORS = [
        'CLICK_NOT_FOUND' => 'Google Ads no encontró el clic.',
        'UNPARSEABLE_GCLID' => 'El identificador de clic tiene un formato inválido.',
        'TOO_RECENT_CLICK' => 'El clic es demasiado reciente para procesar la conversión.',
        'EXPIRED_EVENT' => 'El evento está fuera del plazo de importación.',
        'CONVERSION_PRECEDES_EVENT' => 'La fecha de conversión es anterior al clic.',
        'CLICK_CONVERSION_ALREADY_EXISTS' => 'La conversión del clic ya existe.',
        'DUPLICATE_ORDER_ID' => 'El identificador de pedido está duplicado.',
        'INVALID_CONVERSION_ACTION' => 'La acción de conversión es inválida.',
        'PERMISSION_DENIED' => 'Google Ads denegó el acceso.',
        'UNAUTHENTICATED' => 'Google Ads rechazó la autenticación.',
        'RESOURCE_EXHAUSTED' => 'Google Ads informó que se agotó una cuota.',
    ];

    public function definitions(AiConnector $connector, AiConnectorAccessToken $token): array
    {
        $tools = [];
        foreach (array_keys(AiConnectorCredentialService::DELIVERY_SCOPES) as $name) {
            if (! $token->allowsDelivery($connector, $name)) {
                continue;
            }
            $google = $name === AiConnector::TOOL_GOOGLE_DELIVERIES;
            $properties = [
                'from' => ['type' => 'string', 'format' => 'date', 'description' => 'Primer día incluido.'],
                'to' => ['type' => 'string', 'format' => 'date', 'description' => 'Último día incluido.'],
                'lead_id' => ['type' => 'integer', 'minimum' => 1],
                'result' => ['type' => 'string', 'enum' => $this->results($google)],
                'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000000],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ];
            if ($google) {
                $properties['record_type'] = ['type' => 'string', 'enum' => ['jobs', 'failures'], 'default' => 'jobs',
                    'description' => 'jobs muestra el último resultado por conversión. failures consulta el registro separado de trabajos fallidos.'];
            }
            $required = ['from', 'to'];
            if ($connector->deliveryCustomerGrant() === 0) {
                $properties['customer_id'] = ['type' => 'integer', 'minimum' => 1, 'description' => 'Cliente de LeadsQuality que se desea consultar.'];
                $required[] = 'customer_id';
            }
            $tools[] = [
                'name' => $name, 'title' => AiConnector::AVAILABLE_TOOLS[$name],
                'description' => ($google ? 'Consulta los envíos y fallos registrados por LeadsQuality para Google Ads.'
                    : 'Consulta los intentos de envío a Meta Ads registrados por LeadsQuality.')
                    .' Los resultados describen la entrega técnica. Rango máximo de '.$connector->max_date_range_days.' días.',
                'inputSchema' => ['type' => 'object', 'required' => $required, 'properties' => $properties, 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false],
            ];
        }

        return $tools;
    }

    private function results(bool $google): array
    {
        return $google ? ['success', 'failed', 'partial_failure', 'omitted'] : ['success', 'failed'];
    }

    public function normalize(AiConnector $connector, string $tool, array $arguments): array
    {
        $google = $tool === AiConnector::TOOL_GOOGLE_DELIVERIES;
        $rules = [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'lead_id' => ['sometimes', 'integer', 'min:1'],
            'result' => ['sometimes', 'string', Rule::in($this->results($google))],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
        if ($google) {
            $rules['record_type'] = ['sometimes', 'string', Rule::in(['jobs', 'failures'])];
        }
        if ($connector->deliveryCustomerGrant() === 0) {
            $rules['customer_id'] = ['required', 'integer', 'min:1', 'exists:customers,id'];
        }
        if (array_diff_key($arguments, $rules)) {
            throw new \InvalidArgumentException('La consulta contiene parámetros no permitidos.');
        }
        $filters = Validator::make($arguments, $rules)->validate();
        $from = CarbonImmutable::parse($filters['from']);
        $end = CarbonImmutable::parse($filters['to'])->addDay();
        if ($end->greaterThan($from->addDays(max(1, (int) $connector->max_date_range_days)))) {
            throw new \InvalidArgumentException('El intervalo supera el máximo de días del conector.');
        }

        return $filters + ['page' => 1, 'per_page' => 25];
    }

    public function read(AiConnector $connector, string $tool, array $filters): array
    {
        if (! $connector->allowsTool($tool)) {
            throw new \InvalidArgumentException('El conector no tiene acceso a estos envíos.');
        }
        $google = $tool === AiConnector::TOOL_GOOGLE_DELIVERIES;
        $customerId = (int) ($connector->customer_id ?? $filters['customer_id']);
        $type = $google ? ($filters['record_type'] ?? 'jobs') : 'attempts';
        $query = DB::query()->fromSub($this->records($type)->where('customer_id', $customerId), 'deliveries')
            ->where('recorded_at', '>=', $filters['from'].' 00:00:00')
            ->where('recorded_at', '<', CarbonImmutable::parse($filters['to'])->addDay()->startOfDay())
            ->when(isset($filters['lead_id']), fn ($q) => $q->where('lead_id', $filters['lead_id']))
            ->when(isset($filters['result']), fn ($q) => $q->where('result', $filters['result']))
            ->orderByDesc('recorded_at')->orderByDesc('id');

        $page = $query->simplePaginate((int) $filters['per_page'], ['*'], 'page', (int) $filters['page']);
        $records = [];
        foreach ($page->items() as $row) {
            $record = (array) $row;
            unset($record['error_message'], $record['provider_response']);
            $record['diagnostic'] = $this->diagnostic($row);
            $records[] = $record;
        }

        return [
            'customer_id' => $customerId, 'record_type' => $type,
            'from' => $filters['from'], 'to' => $filters['to'], 'timezone' => config('app.timezone'),
            'records' => $records, 'page' => $page->currentPage(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ];
    }

    private function records(string $type): Builder
    {
        if ($type === 'attempts') {
            return DB::table('facebook_conversion_logs')
                ->select('id', 'lead_id', 'event_name', 'pixel_id', 'attempt', 'response_status', 'error_message')
                ->selectRaw("COALESCE(sent_at, created_at) AS recorded_at, CASE WHEN success THEN 'success' ELSE 'failed' END AS result");
        }
        if ($type === 'failures') {
            return DB::table('google_ads_failed_jobs')
                ->select('id', 'lead_id', 'crm_state_id', 'attempts', 'retried_at', 'error_message')
                ->selectRaw("COALESCE(failed_at, created_at) AS recorded_at, 'failed' AS result");
        }

        $placeholders = implode(', ', array_fill(0, count(self::OMITTED), '?'));

        return DB::table('google_ads_conversion_jobs')
            ->select('id', 'lead_id', 'crm_state_id', 'conversion_action_id', 'attempts', 'error_message')
            ->selectRaw('CASE WHEN success THEN NULL ELSE response END AS provider_response')
            ->selectRaw("COALESCE(processed_at, created_at) AS recorded_at,
                CASE WHEN partial_failure THEN 'partial_failure' WHEN success THEN 'success'
                WHEN payload IS NULL AND error_message IN ($placeholders) THEN 'omitted' ELSE 'failed' END AS result", self::OMITTED);
    }

    private function diagnostic(object $row): ?string
    {
        if ($row->result === 'success') {
            return null;
        }
        if (in_array($row->error_message, self::OMITTED, true) || in_array($row->error_message, self::LOCAL_ERRORS, true)) {
            return $row->error_message;
        }
        if (isset($row->response_status)) {
            $code = data_get(json_decode((string) $row->error_message, true), 'error.code');
            return 'Respuesta HTTP '.(int) $row->response_status.(is_int($code) ? ', código de Meta '.$code : '').'.';
        }
        if (! empty($row->provider_response)) {
            $response = json_decode($row->provider_response, true);
            $error = $response['partialFailureError'] ?? $response['error'] ?? [];
            foreach ((array) data_get($error, 'details.*.errors.*.errorCode.conversionUploadError', []) as $code) {
                if (is_string($code) && isset(self::GOOGLE_ERRORS[$code])) {
                    return self::GOOGLE_ERRORS[$code].' ('.$code.')';
                }
            }
            $status = data_get($error, 'status');
            if (is_string($status) && isset(self::GOOGLE_ERRORS[$status])) {
                return self::GOOGLE_ERRORS[$status];
            }
        }
        return $row->result === 'partial_failure' ? 'Google Ads informó un fallo parcial.' : 'El envío registró un error.';
    }
}
