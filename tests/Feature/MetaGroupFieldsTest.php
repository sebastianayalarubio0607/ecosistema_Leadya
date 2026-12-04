<?php

namespace Tests\Feature;

use Tests\TestCase;

class MetaGroupFieldsTest extends TestCase
{
    public function test_it_renders_the_location_picker_and_both_age_selectors(): void
    {
        $html = view('advertising.meta-group-fields', [
            'panel' => 'panel',
            'control' => 'control',
            'fieldLabel' => 'label',
            'quiet' => 'button',
            'currency' => ['code' => 'COP', 'decimals' => 0],
            'lookup' => [
                'pixels' => [],
                'pages' => [],
                'phones' => [],
                'countries' => ['CO' => 'Colombia'],
                'audiences' => [],
            ],
        ])->render();

        $this->assertStringContainsString('Buscar países', $html);
        foreach (['age_min', 'age_max'] as $field) {
            $this->assertSame(1, preg_match('/<select x-model="group\.' . $field . '"[^>]*>(.*?)<\/select>/s', $html, $select));
            preg_match_all('/<option value="(\d+)">([^<]+)<\/option>/', $select[1], $options);
            $this->assertSame(range(18, 65), array_map('intval', $options[1]));
            $this->assertSame('65+', end($options[2]));
        }
    }
}
