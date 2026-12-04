<?php

namespace Tests\Feature;

use App\Http\Controllers\Advertising\AdvertisingController;
use App\Models\AdvertisingOperation;
use App\Models\Customer;
use App\Models\User;
use App\Services\Advertising\AdvertisingAccount;
use App\Services\Advertising\AdvertisingAccounts;
use App\Services\Advertising\AdvertisingApiException;
use App\Services\Advertising\AdvertisingEditor;
use App\Services\Advertising\AdvertisingFailure;
use App\Services\Advertising\AdvertisingOperations;
use App\Services\Advertising\AdvertisingTransport;
use App\Services\Advertising\CampaignAccountCatalog;
use App\Services\Advertising\CampaignCreationForm;
use App\Services\Advertising\MetaAdvertising;
use App\Services\Advertising\MetaLocations;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class MetaLocationConflictTest extends TestCase
{
    public function test_it_rejects_duplicate_pins_before_sending(): void
    {
        $pin = ['latitude' => 4.711, 'longitude' => -74.072, 'radius' => 16, 'distance_unit' => 'kilometer'];

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Los marcadores 1 y 2 cubren la misma ubicación.');

        MetaLocations::edit(['locations' => [$pin, $pin]], []);
    }

    public function test_it_removes_only_the_selected_inherited_location(): void
    {
        $medellin = ['key' => '200', 'name' => 'Medellín'];
        $targeting = [
            'geo_locations' => [
                'countries' => ['CO'],
                'cities' => [['key' => '100', 'name' => 'Bogotá'], $medellin],
            ],
            'excluded_geo_locations' => ['countries' => ['US']],
            'age_min' => 25,
        ];
        $this->assertSame('Ciudad · Bogotá', MetaLocations::otherInclusions($targeting)['cities:0']);

        $updated = MetaLocations::edit(['countries' => [], 'remove' => ['cities:0']], $targeting);

        $this->assertSame(['cities' => [$medellin]], $updated['geo_locations']);
        $this->assertSame($targeting['excluded_geo_locations'], $updated['excluded_geo_locations']);
        $this->assertSame(25, $updated['age_min']);
    }

    public function test_it_probes_an_ad_set_update_without_applying_it_and_keeps_meta_diagnostics(): void
    {
        $account = new AdvertisingAccount(new Customer, 'meta', '123', 'Cuenta de pruebas');
        $targeting = ['geo_locations' => ['countries' => ['CO']]];
        $diagnostic = ['code' => 100, 'subcode' => 1487756, 'user_message' => 'Elimina una ubicación en conflicto para continuar.'];
        $transport = Mockery::mock(AdvertisingTransport::class);
        $transport->shouldReceive('meta')->once()
            ->with($account, 'POST', '456', ['targeting' => $targeting, 'execution_options' => ['validate_only']], false, true)
            ->andThrow(new AdvertisingApiException('Meta rechazó la solicitud', diagnostic: $diagnostic));

        try {
            (new MetaAdvertising($transport))->validateAdSetUpdate($account, '456', ['native' => ['targeting' => $targeting], 'values' => []], []);
            $this->fail('La validación debe propagar el diagnóstico de Meta.');
        } catch (AdvertisingApiException $exception) {
            $this->assertSame($diagnostic, $exception->diagnostic);
        }

        $operation = new AdvertisingOperation(['platform' => 'meta', 'status' => 'failed', 'action' => 'update', 'after' => ['error' => $diagnostic]]);
        $this->assertStringContainsString('En Lugares del público', AdvertisingFailure::details($operation)['guidance']);
    }

    public function test_it_returns_a_location_conflict_to_the_form_and_skips_the_queue(): void
    {
        $actor = Mockery::mock(User::class);
        $actor->shouldReceive('hasPermission')->with('leadsya.gestion_publicitaria.ver')->andReturn(true);
        $customer = (new Customer)->forceFill(['id' => 1]);
        $account = new AdvertisingAccount($customer, 'meta', '123', 'Cuenta de pruebas');
        $accounts = Mockery::mock(AdvertisingAccounts::class);
        $accounts->shouldReceive('resolve')->with($actor, 1, 'meta', '123', null)->andReturn($account);

        $meta = Mockery::mock(MetaAdvertising::class);
        $before = ['targeting' => ['geo_locations' => ['countries' => ['CO']]]];
        $meta->shouldReceive('find')->once()->with($account, 'group', '456', true)->andReturn(['data' => $before]);
        $meta->shouldReceive('validateAdSetUpdate')->once()->andThrow(new AdvertisingApiException('Meta rechazó la solicitud', diagnostic: ['subcode' => 1487756]));

        $operations = Mockery::mock(AdvertisingOperations::class);
        $snapshot = str_repeat('a', 64);
        $operations->shouldReceive('snapshot')->with($before)->andReturn($snapshot);
        $operations->shouldReceive('provider')->with('meta')->andReturn($meta);
        $operations->shouldReceive('authorize')->once()->with($actor, $account, 'group', 'update');
        $operations->shouldNotReceive('enqueue');

        $catalog = Mockery::mock(CampaignAccountCatalog::class);
        $controller = new AdvertisingController($accounts, new AdvertisingEditor, $operations, new CampaignCreationForm($catalog), $catalog);
        $request = Request::create('/gestion-publicitaria/editar/456?customer_id=1&connection=meta%3A123&resource=group', 'PATCH', [
            'operation_id' => (string) Str::uuid(),
            'snapshot' => $snapshot,
            'structured' => '1',
            'geo' => ['edited' => '1', 'countries' => ['CO'], 'locations' => [
                ['latitude' => 4.711, 'longitude' => -74.072, 'radius' => 16, 'distance_unit' => 'kilometer'],
            ]],
        ]);
        $this->app->instance('request', $request);
        $request->setUserResolver(fn () => $actor);

        $response = $controller->update($request, '456');

        $this->assertStringContainsString('1487756', $response->getSession()->get('errors')->first('geo'));
        $this->assertSame(16, $response->getSession()->getOldInput('geo.locations.0.radius'));
    }
}
