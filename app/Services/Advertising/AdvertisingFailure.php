<?php

namespace App\Services\Advertising;

use App\Models\AdvertisingOperation;

class AdvertisingFailure
{
    public static function details(AdvertisingOperation $operation): array
    {
        $failed = in_array($operation->status, ['failed', 'partial', 'unknown'], true);
        if (! $failed && ! ($operation->status === 'external' && $operation->action !== 'external')) {
            return [];
        }
        $detail = $operation->after['error'] ?? [];
        if ($detail === [] && ! $failed) {
            return [];
        }
        if ($detail === [] && $operation->platform === 'meta'
            && preg_match('/\(HTTP (\d{3})\)\. Código: (\d+)(?:, (\d+))?/', (string) $operation->message, $matches)) {
            $detail = array_filter(['http' => (int) $matches[1], 'code' => (int) $matches[2], 'subcode' => isset($matches[3]) ? (int) $matches[3] : null]);
        }
        $detail['guidance'] = self::guidance($operation, $detail);

        return $detail;
    }

    private static function guidance(AdvertisingOperation $operation, array $detail): string
    {
        if ($operation->status === 'unknown') {
            return 'Consulta la cuenta en la plataforma y verifica qué recursos existen antes de volver a enviar la operación.';
        }
        if ($operation->platform === 'meta' && MetaLocations::isConflict($detail)) {
            return MetaLocations::conflictGuidance();
        }
        if ($operation->status === 'partial') {
            $steps = 'Abre la campaña o el conjunto confirmado desde la bitácora y completa los recursos pendientes.';
            if ($operation->platform === 'meta' && ($detail['code'] ?? null) === 200) {
                return 'Verifica que la cuenta publicitaria esté activa y que la conexión de Leads Quality pueda administrar anuncios en esa cuenta. '.$steps;
            }

            return $steps;
        }
        if ($operation->platform !== 'meta') {
            return 'Revisa el mensaje y los campos indicados antes de enviar otra operación.';
        }
        $code = $detail['code'] ?? null;
        if (in_array($code, [102, 190], true)) {
            return 'Renueva la conexión de Meta y verifica que tenga acceso a la cuenta publicitaria y a la página seleccionada.';
        }
        if (in_array($code, [3, 10], true) || (is_int($code) && $code >= 200 && $code <= 299)) {
            return 'Revisa los permisos en Meta para administrar anuncios y usar la cuenta, la página y los recursos seleccionados.';
        }
        if (in_array($code, [1, 2, 4, 17, 341, 613], true) || ($detail['http'] ?? null) === 429) {
            return 'Espera a que Meta vuelva a aceptar solicitudes. Abre el formulario y revisa la configuración antes de enviar otro intento.';
        }
        $fields = implode(' ', $detail['fields'] ?? []);
        $fieldHints = [
            '/pixel_id|custom_event_type|promoted_object/' => 'Revisa el destino de conversión. Para conversiones web, verifica en el conjunto de anuncios el dataset, el evento y su acceso desde la cuenta.',
            '/budget|spend_cap|bid_amount|bid_strategy/' => 'Revisa el nivel de presupuesto, el importe en la moneda de la cuenta y la estrategia de puja del recurso indicado.',
            '/targeting|audiences|publisher_platforms/' => 'Revisa el público, los países y las ubicaciones que admite la configuración del conjunto.',
            '/lead_gen_form_id|form_id/' => 'Elige un formulario instantáneo activo de la página seleccionada.',
            '/page_id|instagram_user_id/' => 'Verifica la página de Facebook y la identidad de Instagram asignadas al cliente.',
            '/image_hash|video_id|creative/' => 'Revisa el formato y vuelve a seleccionar el contenido multimedia en el anuncio indicado.',
            '/start_time|end_time|stop_time/' => 'Ajusta el calendario y verifica que la fecha de fin sea posterior a la de inicio.',
            '/\.url\b|\blink\b|conversion_domain|url_tags/' => 'Revisa la URL del destino, el dominio y los parámetros de seguimiento.',
        ];
        foreach ($fieldHints as $pattern => $hint) {
            if (preg_match($pattern, $fields)) {
                return $hint;
            }
        }
        if ($code === 100) {
            return 'Meta rechazó un parámetro. Si indicó un campo, corrígelo en el formulario. Para conversiones en sitio web, verifica el dataset y el evento del conjunto de anuncios. El código por sí solo no identifica qué valor debe cambiarse.';
        }

        return $detail['user_message'] ?? 'Revisa el mensaje de la plataforma y la configuración del recurso antes de enviar otra operación.';
    }
}
