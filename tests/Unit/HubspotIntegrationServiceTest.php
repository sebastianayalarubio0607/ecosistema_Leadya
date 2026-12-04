<?php

use App\Http\Services\Integration\HubspotIntegrationService;
use App\Models\Integration;
use App\Models\Lead;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    Schema::create('crm_state', fn (Blueprint $table) => $table->string('id')->primary());
    Schema::create('leads', function (Blueprint $table) {
        $table->id();
        $table->string('email');
        $table->string('name');
        $table->string('phone')->nullable();
        $table->string('crm_id')->nullable();
        $table->string('crm_id_oportunidad')->nullable();
        $table->timestamps();
    });

    Http::preventStrayRequests();
    $this->contacts = 'https://hubspot.test/crm/v3/objects/contacts';
    $this->deals = 'https://hubspot.test/crm/v3/objects/deals';
    $this->match = ['results' => [['id' => '45', 'properties' => ['email' => 'Ana@example.test']]]];
    $this->integration = new Integration([
        'url' => 'https://hubspot.test',
        'tokent' => 'test-token',
        'body' => json_encode(['properties' => [
            'email' => '{{lead->email}}',
            'firstname' => '{{lead->name}}',
            'phone' => '{{lead->phone}}',
            'ramo_de_interes' => 'Salud',
            'numero_empleados' => 0,
            'habeas_data' => false,
        ]]),
        'body_oportunidad' => '{"properties":{"dealname":"Salud","dealstage":"solicitud"}}',
    ]);
    $this->integration->id = 7;
    $this->lead = Lead::create(['name' => 'Ana', 'email' => 'ana@example.test']);
    $this->service = app(HubspotIntegrationService::class);
});

it('creates the contact once and creates a new associated deal on every successful submission', function () {
    Http::fakeSequence()
        ->push(['results' => []])
        ->push(['id' => '45'], 201)
        ->push(['id' => '81'], 201)
        ->push($this->match)
        ->push(['id' => '45'])
        ->push(['id' => '82'], 201);

    expect($this->service->sendToHubspot($this->lead, $this->integration)->successful())->toBeTrue();
    expect($this->lead->fresh()->crm_id_oportunidad)->toBe('7-81');
    $this->lead->update(['name' => 'Ana María', 'phone' => '3001234567']);
    expect($this->service->sendToHubspot($this->lead, $this->integration)->successful())->toBeTrue();
    expect($this->lead->fresh()->crm_id)->toBe('7-45')
        ->and($this->lead->fresh()->crm_id_oportunidad)->toBe('7-82');

    $requests = Http::recorded()->pluck(0);
    expect($requests->map(fn ($request) => [$request->method(), $request->url()])->all())->toBe([
        ['POST', $this->contacts.'/search'], ['POST', $this->contacts], ['POST', $this->deals],
        ['POST', $this->contacts.'/search'], ['PATCH', $this->contacts.'/45'], ['POST', $this->deals],
    ]);
    expect($requests[3]->data()['filterGroups'][0]['filters'][0])->toBe([
        'propertyName' => 'email', 'operator' => 'EQ', 'value' => 'ana@example.test',
    ]);
    expect($requests[1]->data()['properties']['email'])->toBe('ana@example.test');
    expect($requests[4]->data())->toBe(['properties' => [
        'firstname' => 'Ana María', 'phone' => '3001234567', 'ramo_de_interes' => 'Salud',
        'numero_empleados' => 0, 'habeas_data' => false,
    ]]);
    foreach ([$requests[2], $requests[5]] as $dealRequest) {
        expect(data_get($dealRequest->data(), 'associations.0.to.id'))->toBe(45);
    }
});

it('preserves existing properties and still creates a deal when only the email has a value', function () {
    $this->integration->body = '{"properties":{"email":"{{lead->email}}","phone":"{{lead->phone}}","genero":"  "}}';
    Http::fakeSequence()->push($this->match)->push(['id' => '90'], 201);

    expect($this->service->sendToHubspot($this->lead, $this->integration)->successful())->toBeTrue();
    Http::assertSentCount(2);
    expect(Http::recorded()->last()[0]->url())->toBe($this->deals);
});

it('returns a rejected contact update before attempting the deal', function () {
    Http::fakeSequence()->push($this->match)->push(['message' => 'Invalid property'], 400);

    expect($this->service->sendToHubspot($this->lead, $this->integration)->status())->toBe(400);
    $request = Http::recorded()->last()[0];
    expect($request->method())->toBe('PATCH')
        ->and($request->data()['properties'])->not->toHaveKeys(['email', 'phone']);
    Http::assertSentCount(2);
});

it('refuses to write when the search result has a different email', function () {
    Http::fakeSequence()->push(['results' => [['id' => '45', 'properties' => ['email' => 'otra@example.test']]]]);

    expect(fn () => $this->service->sendToHubspot($this->lead, $this->integration))
        ->toThrow(RuntimeException::class, 'HubSpot no devolvió un contacto identificable');
    Http::assertSentCount(1);
});
