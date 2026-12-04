<?php

namespace App\Http\Services\AiConnectors;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PlatformTools
{
    public const PLATFORMS = ['meta' => 'Meta Ads', 'google' => 'Google Ads'];

    // Etiqueta, alcance OAuth y campos de entrada. La cuenta se exige en todas las llamadas.
    public const CATALOG = [
        'meta_campaigns' => ['Consultar campañas, conjuntos y anuncios', 'meta:read', ['level']],
        'meta_performance' => ['Consultar rendimiento de campañas', 'meta:read', ['from', 'to']],
        'meta_create_campaign' => ['Crear campaña de tráfico en pausa', 'meta:write', ['name']],
        'meta_create_ad' => ['Crear anuncio en pausa con creativo existente', 'meta:write', ['name', 'adset_id', 'creative_id']],
        'meta_edit_ad' => ['Cambiar el creativo de un anuncio', 'meta:write', ['ad_id', 'creative_id']],
        'meta_budget' => ['Cambiar presupuesto diario de campaña', 'meta:write', ['campaign_id', 'amount']],
        'meta_activate' => ['Activar campaña, conjunto o anuncio', 'meta:write', ['level', 'entity_id']],
        'google_campaigns' => ['Consultar campañas y presupuestos', 'google:read', []],
        'google_performance' => ['Consultar rendimiento de campañas', 'google:read', ['from', 'to']],
        'google_create_asset' => ['Crear un recurso de texto independiente', 'google:write', ['text']],
        'google_create_label' => ['Crear etiqueta', 'google:write', ['name']],
        'google_rename_label' => ['Renombrar etiqueta', 'google:write', ['label_id', 'name']],
        'google_apply_label' => ['Aplicar etiqueta a una campaña', 'google:write', ['campaign_id', 'label_id']],
    ];

    public static function platform(string $tool): string
    {
        return explode(':', self::CATALOG[$tool][1])[0];
    }

    public static function writes(string $tool): bool
    {
        return str_ends_with(self::CATALOG[$tool][1], ':write');
    }

    private static function fields(): array
    {
        $id = ['type' => 'string', 'pattern' => '^[1-9][0-9]{0,24}$'];

        return [
            'account' => ['type' => 'string', 'pattern' => '^[0-9]{1,25}$'],
            'level' => ['type' => 'string', 'enum' => ['campaign', 'adset', 'ad']],
            'entity_id' => $id, 'ad_id' => $id, 'adset_id' => $id, 'creative_id' => $id,
            'campaign_id' => $id, 'label_id' => $id,
            'amount' => ['type' => 'string', 'pattern' => '^(?:0\.(?:0[1-9]|[1-9][0-9]?)|[1-9][0-9]{0,9}(?:\.[0-9]{1,2})?)$', 'description' => 'Importe diario en la moneda de la cuenta, por ejemplo 70000 o 100.50.'],
            'name' => ['type' => 'string', 'maxLength' => 80],
            'text' => ['type' => 'string', 'maxLength' => 80],
            'from' => ['type' => 'string', 'format' => 'date'],
            'to' => ['type' => 'string', 'format' => 'date'],
        ];
    }

    public static function changeDescription(string $tool, array $args, array $context, ?string $accountName): string
    {
        $account = 'Cuenta '.($accountName ? $accountName.' ' : '').'('.$args['account'].')';
        $change = match ($tool) {
            'meta_budget' => "Campaña {$context['campaña']} ({$args['campaign_id']})\nPresupuesto diario de {$context['presupuesto_diario_actual']} a {$args['amount']} {$context['moneda']}.",
            'meta_activate' => "Activar {$context['entidad']} ({$args['entity_id']}). La activación puede iniciar gasto.",
            'meta_create_campaign' => "Crear la campaña de tráfico «{$args['name']}» en pausa.",
            'meta_create_ad' => "Crear el anuncio «{$args['name']}» en pausa en el conjunto {$args['adset_id']}, con el creativo {$args['creative_id']}.",
            'meta_edit_ad' => "Anuncio {$context['anuncio']} ({$args['ad_id']})\nReemplazar el creativo {$context['creativo_actual']} por {$args['creative_id']}.",
            'google_create_asset' => "Crear un recurso de texto independiente con el contenido «{$args['text']}».",
            'google_create_label' => "Crear la etiqueta «{$args['name']}».",
            'google_rename_label' => "Cambiar el nombre de la etiqueta {$args['label_id']} a «{$args['name']}».",
            'google_apply_label' => "Aplicar la etiqueta {$args['label_id']} a la campaña {$args['campaign_id']}.",
        };

        return $account."\n".$change;
    }

    public static function definition(string $tool, array $accounts): array
    {
        [$title, , $fields] = self::CATALOG[$tool];
        $required = ['account', ...$fields];
        $properties = array_intersect_key(self::fields(), array_flip($required));
        $properties['account']['enum'] = array_map('strval', array_keys($accounts));
        $write = self::writes($tool);

        return [
            'name' => $tool, 'title' => $title,
            'description' => $title.($write ? '. Requiere confirmación en la conversación.' : '.'),
            'inputSchema' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => ! $write, 'destructiveHint' => $write, 'openWorldHint' => true],
        ];
    }

    public static function validate(string $tool, array $args, array $accounts, int $maxDays): array
    {
        $schema = self::definition($tool, $accounts)['inputSchema'];
        if (array_diff(array_keys($args), $schema['required'])) {
            throw new \InvalidArgumentException('Hay campos no permitidos para esta acción.');
        }
        $rules = [];
        foreach ($schema['properties'] as $key => $property) {
            $rules[$key] = ['bail', 'required', 'string'];
            if (isset($property['enum'])) {
                $rules[$key][] = Rule::in($property['enum']);
            }
            if (isset($property['pattern'])) {
                $rules[$key][] = 'regex:/'.$property['pattern'].'/D';
            }
            if (isset($property['maxLength'])) {
                $rules[$key][] = 'max:'.$property['maxLength'];
                $rules[$key][] = 'not_regex:/[\p{C}]/u';
            }
            if (isset($property['format'])) {
                $rules[$key][] = 'date_format:Y-m-d';
            }
        }
        $validated = Validator::make($args, $rules)->validate();
        if (isset($validated['to'])) {
            $days = (new \DateTimeImmutable($validated['from']))->diff(new \DateTimeImmutable($validated['to']));
            if ($days->invert || $days->days + 1 > $maxDays) {
                throw new \InvalidArgumentException('El intervalo de fechas supera el permitido.');
            }
        }
        if (isset($validated['amount']) && str_contains($validated['amount'], '.')) {
            $validated['amount'] = rtrim(rtrim($validated['amount'], '0'), '.');
        }
        ksort($validated);

        return $validated;
    }
}
