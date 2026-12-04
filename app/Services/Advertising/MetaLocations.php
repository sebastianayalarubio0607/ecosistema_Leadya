<?php

namespace App\Services\Advertising;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MetaLocations
{
    public const LIMIT = 30;

    private const OTHER_INCLUSIONS = [
        'regions' => 'Región', 'cities' => 'Ciudad', 'zips' => 'Código postal', 'places' => 'Lugar',
        'geo_markets' => 'Área de mercado', 'country_groups' => 'Grupo de países',
        'electoral_districts' => 'Distrito electoral',
    ];

    public static function isConflict(array $diagnostic): bool
    {
        return in_array($diagnostic['subcode'] ?? null, [1487756, '1487756'], true);
    }

    public static function conflictGuidance(): string
    {
        return 'En Lugares del público, quita la ubicación que se superpone con otra. Si quieres llegar solo a los radios, desmarca el país completo que los contiene. Revisa también las ciudades y regiones guardadas y los marcadores duplicados.';
    }

    public static function countries(): array
    {
        $countries = trans('advertising_countries', [], 'es');
        asort($countries, SORT_NATURAL | SORT_FLAG_CASE);

        return $countries;
    }

    public static function rules(string $path, array $countries): array
    {
        return [
            $path.'countries' => 'array|list|max:30',
            $path.'countries.*' => ['required', 'distinct', Rule::in(array_keys($countries))],
            $path.'locations' => 'array|list|max:'.self::LIMIT,
            $path.'locations.*' => 'required|array:latitude,longitude,radius,distance_unit',
            $path.'locations.*.latitude' => 'required|numeric|between:-90,90',
            $path.'locations.*.longitude' => 'required|numeric|between:-180,180',
            $path.'locations.*.radius' => Rule::forEach(static fn ($value, $attribute, $data, $pin) => [
                'required', 'numeric', ($pin['distance_unit'] ?? null) === 'mile' ? 'between:1,50' : 'between:1,80',
            ]),
            $path.'locations.*.distance_unit' => 'required|in:kilometer,mile',
        ];
    }

    public static function native(array $data): array
    {
        return [
            'countries' => $data['countries'] ?? [],
            'custom_locations' => array_map(static fn ($pin) => [
                'latitude' => (float) $pin['latitude'],
                'longitude' => (float) $pin['longitude'],
                'radius' => (float) $pin['radius'],
                'distance_unit' => $pin['distance_unit'] ?? 'kilometer',
            ], $data['locations'] ?? []),
        ];
    }

    public static function editRules(): array
    {
        return self::rules('geo.', self::countries()) + [
            'geo.remove' => 'array|list|max:250',
            'geo.remove.*' => ['required', 'string', 'max:40', 'distinct'],
        ];
    }

    public static function otherInclusions(array $targeting): array
    {
        $locations = [];
        foreach (self::OTHER_INCLUSIONS as $type => $label) {
            foreach ($targeting['geo_locations'][$type] ?? [] as $index => $location) {
                $name = is_array($location) ? ($location['name'] ?? $location['key'] ?? $location['country_code'] ?? null) : $location;
                $locations[$type.':'.$index] = $name ? $label.' · '.$name : $label.' '.($index + 1);
            }
        }

        return $locations;
    }

    public static function validateDistinctPins(array $pins, string $field): void
    {
        $seen = [];
        foreach ($pins as $index => $pin) {
            $radiusInMeters = $pin['radius'] * ($pin['distance_unit'] === 'mile' ? 1609.344 : 1000);
            $key = sprintf('%.6F:%.6F:%.1F', $pin['latitude'], $pin['longitude'], $radiusInMeters);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([$field => 'Los marcadores '.($seen[$key] + 1).' y '.($index + 1).' cubren la misma ubicación. Quita uno para continuar.']);
            }
            $seen[$key] = $index;
        }
    }

    public static function current(array $targeting): array
    {
        $geo = $targeting['geo_locations'] ?? [];

        return [
            'countries' => array_values($geo['countries'] ?? []),
            'locations' => array_values(array_map(static fn ($pin) => [
                'latitude' => $pin['latitude'], 'longitude' => $pin['longitude'], 'radius' => $pin['radius'],
                'distance_unit' => $pin['distance_unit'] ?? 'kilometer',
            ], $geo['custom_locations'] ?? [])),
        ];
    }

    public static function pinLabel(array $pin): string
    {
        return $pin['latitude'].', '.$pin['longitude'].' + '.$pin['radius'].($pin['distance_unit'] === 'mile' ? ' mi' : ' km');
    }

    public static function edit(array $input, array $targeting): array
    {
        $rules = self::editRules();
        $rules['geo.remove.*'][] = Rule::in(array_keys(self::otherInclusions($targeting)));
        $data = Validator::make(['geo' => $input], $rules)->validate()['geo'] ?? [];
        $changes = self::native($data);
        self::validateDistinctPins($changes['custom_locations'], 'geo');
        $geo = $targeting['geo_locations'] ?? [];
        foreach ($data['remove'] ?? [] as $item) {
            [$type, $index] = explode(':', $item, 2);
            unset($geo[$type][$index]);
        }
        foreach (array_intersect_key($geo, self::OTHER_INCLUSIONS) as $type => $locations) {
            $geo[$type] = array_values($locations);
        }
        $excludedCountries = array_intersect($changes['countries'], $targeting['excluded_geo_locations']['countries'] ?? []);
        if ($excludedCountries !== []) {
            $countries = self::countries();
            $names = array_map(fn ($code) => $countries[$code], $excludedCountries);
            throw ValidationException::withMessages(['geo' => 'Desmarca estos países incluidos porque ya están excluidos: '.implode(', ', $names).'.']);
        }
        $otherLocations = array_diff_key($geo, array_flip(['countries', 'custom_locations', 'location_types']));
        if (array_filter($changes + $otherLocations) === []) {
            throw ValidationException::withMessages(['geo' => 'Selecciona un país, agrega un marcador o conserva una ubicación de Meta.']);
        }

        $originalPins = $geo['custom_locations'] ?? [];
        foreach ($changes['custom_locations'] as &$pin) {
            foreach ($originalPins as $original) {
                if ((float) $original['latitude'] === $pin['latitude'] && (float) $original['longitude'] === $pin['longitude']
                    && ($original['distance_unit'] ?? 'kilometer') === $pin['distance_unit']) {
                    $pin += $original;
                    break;
                }
            }
        }
        unset($pin);
        $targeting['geo_locations'] = array_filter(array_replace($geo, $changes));

        return $targeting;
    }
}
