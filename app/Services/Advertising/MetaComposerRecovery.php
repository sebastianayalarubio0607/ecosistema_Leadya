<?php

namespace App\Services\Advertising;

class MetaComposerRecovery
{
    public static function requiresSpecialCategory(array $draft, array $steps): bool
    {
        $categories = (array) ($draft['campaign']['categories'] ?? []);
        $reviewed = $steps[0]['settings']['Categorías de anuncios especiales'] ?? 'Ninguna';

        return array_diff($categories, ['NONE', 'Ninguna']) !== [] || $reviewed !== 'Ninguna';
    }

    public static function pendingDraft(array $recovery, string $step, array $target): array
    {
        $draft = $recovery['draft'] ?? [];
        $files = $recovery['uploads'] ?? [];
        $values = data_get($draft, $step);
        if (! is_array($values)) {
            return [];
        }
        $resource = $target['resource'];
        $uploads = [];
        if ($resource === 'ad' && isset($files[$step])) {
            $uploads['ads.0'] = $files[$step];
        }
        if ($resource === 'group') {
            foreach ($values['ads'] ?? [] as $index => $ad) {
                $file = $files[$step.'.ads.'.$index] ?? null;
                if ($file !== null) {
                    $uploads['groups.0.ads.'.$index] = $file;
                }
            }
        }

        return ['draft' => ['parent' => $target['parent'], ($resource === 'group' ? 'groups' : 'ads') => [$values]], 'uploads' => $uploads];
    }

    public static function legacyDraft(array $steps, array $lookup, ?array $campaignForm, array $parents): array
    {
        $root = $steps[0];
        $draft = [];
        if ($root['resource'] === 'campaign') {
            $settings = $root['settings'];
            $draft['campaign'] = ['name' => $root['name']];
            foreach ($campaignForm['sections'] as $fields) {
                foreach ($fields as $key => $field) {
                    $value = $settings[$field['label']] ?? null;
                    if ($value === null && $field['type'] === 'money' && isset($lookup['currency']['code'])) {
                        $value = $settings[$field['label'].' ('.$lookup['currency']['code'].')'] ?? null;
                    }
                    if ($value === null) {
                        continue;
                    }
                    $draft['campaign'][$key] = match ($field['type']) {
                        'multiple' => self::many($value, $field['options']),
                        'select' => self::one($value, $field['options']),
                        default => $value,
                    };
                }
            }
            if (($settings['Moneda'] ?? null) !== ($lookup['currency']['code'] ?? null)) {
                unset($draft['campaign']['amount'], $draft['campaign']['spend_cap']);
            }
        } else {
            $draft['parent'] = self::one($root['parent'] ?? null, array_column($parents, 'name', 'id'));
        }
        foreach ($steps as $step) {
            if ($step['resource'] === 'group') {
                $draft['groups'][] = self::group($step, $lookup);
            }
            if ($step['resource'] === 'ad') {
                if (! empty($draft['groups'])) {
                    $draft['groups'][array_key_last($draft['groups'])]['ads'][] = self::ad($step, $lookup);
                } else {
                    $draft['ads'][] = self::ad($step, $lookup);
                }
            }
        }

        return $draft;
    }

    public static function legacyCopy(array $steps): array
    {
        $root = $steps[0] ?? null;
        if (! preg_match('/^(.*) \((\d{1,25})\)$/sD', $root['settings']['Origen'] ?? '', $match)) {
            return [];
        }
        $suffix = str_starts_with($root['name'], $match[1]) ? trim(substr($root['name'], strlen($match[1]))) : '';

        return ['copy_id' => $match[2], 'children' => count($steps) > 1, 'suffix' => $suffix ?: '(copia)'];
    }

    public static function restoreConversionDefaults(array $draft, array $history, array $lookup): array
    {
        $settings = $history[0]['settings'] ?? [];
        $pixel = $draft['campaign']['pixel_id'] ?? self::one($settings['Píxel o conjunto de datos'] ?? null, $lookup['pixels']);
        $event = $draft['campaign']['conversion_event'] ?? self::one($settings['Evento de conversión'] ?? null, MetaComposition::EVENTS);
        foreach ($draft['groups'] ?? [] as $index => $group) {
            if (($group['destination'] ?? null) !== 'WEBSITE' || ! in_array($group['goal'] ?? null, ['OFFSITE_CONVERSIONS', 'VALUE'], true)) {
                continue;
            }
            if (! filled($group['pixel'] ?? null) && isset($lookup['pixels'][$pixel])) {
                $draft['groups'][$index]['pixel'] = $pixel;
                if (! filled($group['event'] ?? null) && isset(MetaComposition::EVENTS[$event])) {
                    $draft['groups'][$index]['event'] = $event;
                }
            }
        }
        unset($draft['campaign']['pixel_id'], $draft['campaign']['conversion_event'], $draft['campaign']['page_id']);

        return $draft;
    }

    private static function group(array $step, array $lookup): array
    {
        $s = $step['settings'];
        $currency = preg_quote($lookup['currency']['code'] ?? '-', '/');
        preg_match('/^(Diario|Total) (\d+(?:[.,]\d+)?) '.$currency.'$/D', $s['Presupuesto'] ?? '', $budget);
        preg_match('/^(\d+(?:[.,]\d+)?) '.$currency.'$/D', $s['Costo por resultado'] ?? '', $bid);
        preg_match('/^(\d+) a (\d+)\+?$/D', $s['Edad'] ?? '', $age);
        $placements = self::many($s['Ubicaciones'] ?? null, MetaComposition::PLATFORMS);

        return [
            'name' => $step['name'], 'destination' => self::one($s['Destino'] ?? null, MetaComposition::DESTINATIONS),
            'goal' => self::one($s['Objetivo'] ?? null, MetaComposition::GOALS),
            'pixel' => self::one($s['Dataset'] ?? null, $lookup['pixels']),
            'event' => self::one($s['Evento'] ?? null, MetaComposition::EVENTS),
            'page' => self::one($s['Página'] ?? null, $lookup['pages']),
            'phone' => self::one($s['WhatsApp'] ?? null, $lookup['phones']), 'store_url' => $s['App'] ?? '',
            'budget_type' => ($budget[1] ?? null) === 'Total' ? 'total' : 'daily',
            'budget' => $budget[2] ?? '', 'bid_cap' => $bid[1] ?? '',
            'start' => $s['Inicio'] ?? '', 'end' => $s['Fin'] ?? '',
            'countries' => self::many($s['Países'] ?? null, $lookup['countries']),
            'locations' => self::pins($s['Marcadores'] ?? ''),
            'age_min' => $age[1] ?? '', 'age_max' => $age[2] ?? '',
            'gender' => self::one($s['Sexo'] ?? null, ['all' => 'Todos', '1' => 'Hombres', '2' => 'Mujeres']) ?: 'all',
            'audience_mode' => ($s['Público'] ?? null) === 'Manual' ? 'manual' : 'automatic',
            'audiences' => self::many($s['Públicos incluidos'] ?? null, $lookup['audiences']),
            'excluded_audiences' => self::many($s['Públicos excluidos'] ?? null, $lookup['audiences']),
            'placement_mode' => ($s['Ubicaciones'] ?? 'Automáticas') === 'Automáticas' ? 'automatic' : 'manual',
            'placements' => $placements,
            'devices' => self::many($s['Dispositivos'] ?? null, ['mobile' => 'Móvil', 'desktop' => 'Computador']),
            'ads' => [],
        ];
    }

    private static function pins(string $summary): array
    {
        $pins = [];
        foreach (explode(' · ', $summary) as $line) {
            if (preg_match('/^(-?\d+(?:\.\d+)?), (-?\d+(?:\.\d+)?) \+ (\d+(?:\.\d+)?) (km|mi)$/D', $line, $match)) {
                $pins[] = [
                    'latitude' => (float) $match[1], 'longitude' => (float) $match[2], 'radius' => (float) $match[3],
                    'distance_unit' => $match[4] === 'mi' ? 'mile' : 'kilometer',
                ];
            }
        }

        return $pins;
    }

    private static function ad(array $step, array $lookup): array
    {
        $s = $step['settings'];
        $page = self::one($s['Página de Facebook'] ?? null, $lookup['pages']);
        $forms = array_filter($lookup['forms'], fn ($form) => $form['page'] === $page);
        $images = array_column($lookup['images'], 'name', 'id');
        $resource = $s['Recursos'] ?? '';
        preg_match('/^Video (\d+)(?: · (.*))?$/D', $resource, $video);
        preg_match('/\((\d+)\)$/D', $s['Contenido'] ?? '', $creative);

        return [
            'name' => $step['name'], 'page' => $page,
            'instagram' => self::one($s['Instagram'] ?? null, $lookup['instagram'][$page] ?? []),
            'format' => isset($s['Contenido']) ? 'existing' : match ($s['Formato'] ?? '') {
                'Video' => 'video', 'Secuencia' => 'carousel', default => 'image',
            },
            'image' => self::one($video[2] ?? $resource, $images),
            'images' => self::many($resource, $images), 'video' => $video[1] ?? '', 'creative_id' => $creative[1] ?? '',
            'form_id' => self::one($s['Formulario'] ?? null, array_column($forms, 'name', 'id')),
            'url' => ($s['Destino'] ?? null) === 'Sitio web' ? ($s['URL'] ?? '') : '',
            'display_url' => $s['Enlace visible'] ?? '', 'url_tags' => $s['Parámetros de URL'] ?? '',
            'conversion_domain' => $s['Dominio de conversión'] ?? '',
            'text' => $s['Texto principal'] ?? '', 'title' => $s['Título'] ?? '', 'description' => $s['Descripción'] ?? '',
            'cta' => self::one($s['Llamada a la acción'] ?? null, MetaComposition::CALLS) ?: 'LEARN_MORE',
        ];
    }

    private static function one(?string $label, array $options): string
    {
        $matches = $label === null ? [] : array_keys($options, $label, true);

        return count($matches) === 1 ? (string) $matches[0] : '';
    }

    private static function many(?string $label, array $options): array
    {
        $exact = self::one($label, $options);
        if ($exact !== '') {
            return [$exact];
        }

        return array_values(array_unique(array_filter(array_map(fn ($name) => self::one($name, $options), explode(', ', $label ?? '')))));
    }
}
