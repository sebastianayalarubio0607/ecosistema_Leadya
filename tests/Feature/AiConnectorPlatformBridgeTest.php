<?php

namespace Tests\Feature;

use App\Http\Services\AiConnectors\AiConnectorCredentialService;
use App\Http\Services\AiConnectors\AiConnectorQueryCacheService;
use App\Models\AiConnector;
use App\Models\GoogleAdsCredential;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as Outgoing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiConnectorPlatformBridgeTest extends TestCase
{
    private AiConnector $connector;

    private string $bearer;

    private const META = '12345678901';

    private const GOOGLE = '1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        DB::purge('sqlite');
        Schema::create('users', fn (Blueprint $t) => $t->id());
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('id_Gads')->nullable();
        });
        Schema::create('meta_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->boolean('is_active');
            $t->string('token_type');
            $t->string('purpose')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->string('long_lived_token');
            $t->string('short_lived_token')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
        });
        Schema::create('meta_ad_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('meta_account_id');
            $t->string('status')->default('active');
            $t->unsignedBigInteger('customer_id');
        });
        Schema::create('customer_meta_ad_account', function (Blueprint $t) {
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('meta_ad_account_id');
        });
        foreach ([
            '2026_04_27_150000_create_google_ads_credentials_table',
            '2026_08_23_220000_create_ai_connectors_table', '2026_08_23_220100_create_ai_connector_access_tokens_table',
            '2026_08_23_220200_create_ai_connector_query_logs_table', '2026_08_24_000000_create_ai_connector_oauth_authorization_codes_table',
            '2026_08_24_000100_add_resource_and_refresh_tokens_to_ai_connector_oauth_tables',
            '2026_11_25_210000_add_platform_bridge_to_ai_connectors',
            '2026_12_01_000100_bind_ai_conversion_grants',
        ] as $file) {
            (require database_path("migrations/{$file}.php"))->up();
        }
        Http::preventStrayRequests();
        DB::table('customers')->insert(['id' => 1, 'name' => 'Cliente', 'id_Gads' => self::GOOGLE]);
        DB::table('meta_access_tokens')->insert(['id' => 1, 'name' => 'Meta', 'is_active' => 1,
            'token_type' => 'user_access_token', 'long_lived_token' => 'fake-meta-only']);
        DB::table('meta_ad_accounts')->insert(['name' => 'Meta cuenta', 'meta_account_id' => 'act_'.self::META, 'customer_id' => 1]);
        GoogleAdsCredential::create(['mcc_developer_token' => 'dev', 'client_id' => 'client', 'client_secret' => 'secret',
            'refresh_token' => 'refresh', 'access_token' => 'fake-google', 'access_token_expires_at' => now()->addHour(), 'is_active' => true]);
        [$this->connector] = app(AiConnectorCredentialService::class)->create(['name' => 'QA', 'customer_id' => 1,
            'is_active' => true, 'min_request_interval_seconds' => 0, 'access_token_ttl_minutes' => 60, 'allowed_tools' => [],
            'platform_bindings' => [
                'meta' => ['tools' => ['meta_budget', 'meta_create_campaign'], 'accounts' => [self::META], 'credential_id' => 1],
                'google' => ['tools' => ['google_create_label'], 'accounts' => [self::GOOGLE], 'credential_id' => 1],
            ]]);
        $this->bearer = $this->issue(['meta:write', 'google:write']);
    }

    private function issue(array $scopes): string
    {
        return app(AiConnectorCredentialService::class)->issueAccessToken($this->connector, $scopes)['access_token'];
    }

    private function rpc(string $method, array $params = []): array
    {
        $params['_meta'] = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => ['elicitation' => ['form' => (object) []]]];

        return $this->withToken($this->bearer)->postJson('/api/ai-connectors/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params,
        ])->assertOk()->json('result');
    }

    private function action(string $name, array $args, ?string $state = null, bool $accept = true): array
    {
        $params = ['name' => $name, 'arguments' => $args];
        if ($state !== null) {
            $params['requestState'] = $state;
            $params['inputResponses'] = ['approval' => ['action' => $accept ? 'accept' : 'decline', 'content' => ['approve' => $accept]]];
        }

        return $this->rpc('tools/call', $params);
    }

    public function test_budget_proposal_checks_identity_target_and_amount_and_only_executes_once(): void
    {
        Http::fake(function (Outgoing $request) {
            if ($request->method() === 'POST') {
                $this->assertSame(70000, (int) $request['daily_budget']);
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer fake-meta-only'));

                return Http::response(['success' => true]);
            }

            return Http::response(str_contains($request->url(), '/act_') ? ['currency' => 'COP'] :
                ['id' => '42', 'name' => 'Campaña', 'account_id' => self::META, 'daily_budget' => '50000', 'objective' => 'OUTCOME_TRAFFIC']);
        });
        $args = ['account' => self::META, 'campaign_id' => '42', 'amount' => '70000'];
        $proposal = $this->action('meta_budget', $args);
        $state = $proposal['requestState'];
        $this->assertStringContainsString('50000', $proposal['inputRequests']['approval']['params']['message']);
        $this->assertStringContainsString('COP', $proposal['inputRequests']['approval']['params']['message']);
        $this->assertTrue($this->action('meta_budget', array_merge($args, ['amount' => '90000']), $state)['isError']);
        $original = $this->bearer;
        $this->bearer = $this->issue(['meta:write']);
        $this->assertTrue($this->action('meta_budget', $args, $state)['isError']);
        $this->bearer = $original;
        Http::assertNotSent(fn ($r) => $r->method() === 'POST');
        $this->assertSame('applied', $this->action('meta_budget', $args, $state)['structuredContent']['status']);
        $this->assertTrue($this->action('meta_budget', $args, $state)['isError']);
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST'));
    }

    public function test_google_validates_before_confirmation_and_never_executes_a_decline(): void
    {
        Http::fake(['googleads.googleapis.com/*' => Http::response(['results' => [['resourceName' => 'customers/'.self::GOOGLE.'/labels/9']]])]);
        $args = ['account' => self::GOOGLE, 'name' => 'Seguimiento'];
        $proposal = $this->action('google_create_label', $args);
        $this->assertSame('cancelled', $this->action('google_create_label', $args, $proposal['requestState'], false)['structuredContent']['status']);
        Http::assertNotSent(fn ($r) => $r['validateOnly'] === false);
        $proposal = $this->action('google_create_label', $args);
        $this->assertSame('applied', $this->action('google_create_label', $args, $proposal['requestState'])['structuredContent']['status']);
        $this->assertCount(1, Http::recorded(fn ($r) => $r['validateOnly'] === false));
    }

    public function test_scopes_accounts_and_revocation_constrain_listing_and_calls(): void
    {
        $this->assertCount(3, $this->rpc('tools/list')['tools']);
        $this->assertTrue($this->action('google_create_label', ['account' => '9999999999', 'name' => 'Etiqueta'])['isError']);
        $args = ['account' => self::META, 'name' => 'Campaña'];
        $pending = $this->action('meta_create_campaign', $args);
        $this->connector->update(['platform_bindings' => []]);
        $this->assertTrue($this->action('meta_create_campaign', $args, $pending['requestState'])['isError']);
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $this->bearer = $this->issue(['general-leads:read']);
        $this->assertTrue($this->action('meta_create_campaign', $args)['isError']);
        Http::assertNothingSent();
    }

    public function test_ambiguous_platform_result_blocks_retry(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response([], 503)]);
        $args = ['account' => self::META, 'name' => 'Campaña'];
        $pending = $this->action('meta_create_campaign', $args);
        $this->assertTrue($this->action('meta_create_campaign', $args, $pending['requestState'])['isError']);
        $this->assertTrue($this->action('meta_create_campaign', $args)['isError']);
        $this->assertDatabaseHas('ai_connector_changes', ['status' => 'unknown']);
        Http::assertSentCount(1);
    }

    public function test_provider_denial_is_visible_and_private_provider_payload_is_not_returned(): void
    {
        Http::fake(['googleads.googleapis.com/*' => Http::response(['sensitive' => 'provider-debug-data'], 403)]);
        $result = $this->action('google_create_label', ['account' => self::GOOGLE, 'name' => 'Etiqueta']);
        $this->assertTrue($result['isError']);
        $this->assertStringNotContainsString('provider-debug-data', json_encode($result));
        $preview = app(\App\Http\Services\AiConnectors\PlatformBindings::class)->preview($this->connector, 'google');
        $this->assertStringContainsString('Google denegó', $preview['warnings'][0]);
    }

    public function test_meta_selector_labels_unnamed_credentials_and_preserves_the_selected_id(): void
    {
        $tokens = DB::table('meta_access_tokens');
        $tokens->where('id', 1)->update(['name' => null]);
        $system = ['is_active' => true, 'token_type' => 'system_access_token', 'long_lived_token' => 'test-only'];
        $tokens->insert([
            ['id' => 2, 'name' => '  ', 'purpose' => 'general'] + $system,
            ['id' => 3, 'name' => 'Agencia', 'purpose' => 'general'] + $system,
            ['id' => 4, 'name' => null, 'purpose' => 'whatsapp'] + $system,
        ]);

        $data = app(\App\Http\Controllers\AiConnectors\AiConnectorController::class)->edit($this->connector)->getData();
        $this->assertSame([1 => 'Meta Ads · Usuario #1', 2 => 'Meta Ads · Usuario del sistema #2', 3 => 'Agencia'],
            $data['platformOptions']['meta']['credentials']);
        $html = view('ai_connectors.platform_fields', $data)->render();
        $this->assertMatchesRegularExpression('/<option value="1"\s+selected[^>]*>Meta Ads · Usuario #1<\/option>/', $html);
        $this->assertStringNotContainsString('test-only', $html);
    }

    public function test_admin_can_render_edit_save_empty_permissions_and_preview(): void
    {
        $controller = app(\App\Http\Controllers\AiConnectors\AiConnectorController::class);
        $data = $controller->edit($this->connector)->getData();
        $html = view('ai_connectors._form', $data)->render();
        $localSection = explode('Permisos de Meta Ads', explode('Permisos de LeadsQuality', $html, 2)[1], 2)[0];
        $this->assertStringContainsString(AiConnector::TOOL_META_DELIVERIES, $localSection);
        $this->assertStringContainsString(AiConnector::TOOL_GOOGLE_DELIVERIES, $localSection);
        $this->assertStringContainsString('Permisos de Meta Ads', $html);
        $this->assertStringContainsString('Permisos de Google Ads', $html);
        $this->assertStringContainsString(self::GOOGLE, $html);
        $request = \Illuminate\Http\Request::create('/conectores-ia/1', 'PUT', [
            'name' => 'QA', 'is_active' => 1, 'allow_ad_metrics' => 0, 'customer_id' => 1,
            'max_requests_per_minute' => 20, 'max_requests_per_day' => 1000, 'min_request_interval_seconds' => 1,
            'max_date_range_days' => 31, 'cache_ttl_seconds' => 300, 'access_token_ttl_minutes' => 60,
            'platform_bindings' => ['meta' => ['credential_id' => null], 'google' => ['credential_id' => null]],
        ]);
        $controller->update($request, $this->connector);
        $saved = $this->connector->fresh();
        $this->assertSame([], $saved->allowedToolNames());
        $this->assertSame([], $saved->platform_bindings);
        $html = view('ai_connectors.capabilities', $controller->show($saved)->getData())->render();
        $this->assertStringContainsString('Sin consultas habilitadas', $html);
        $this->assertStringContainsString('Sin acciones disponibles', $html);
    }

    public function test_read_tool_projects_provider_fields_and_restricts_date_range(): void
    {
        $bindings = $this->connector->platform_bindings;
        $bindings['meta']['tools'] = ['meta_performance'];
        $this->connector->update(['platform_bindings' => $bindings]);
        $this->bearer = $this->issue(['meta:read']);
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['campaign_id' => '5', 'spend' => '4000', 'access_token' => 'private']],
            'paging' => ['next' => 'secret-url']])]);
        $args = ['account' => self::META, 'from' => '2026-11-03', 'to' => '2026-11-04'];
        $this->assertTrue($this->action('meta_performance', array_merge($args, ['to' => '2027-01-01']))['isError']);
        $result = $this->action('meta_performance', $args)['structuredContent'];
        $this->assertSame(['rows' => [['campaign_id' => '5', 'spend' => '4000']], 'truncated' => true], $result);
        Http::assertSentCount(1);
    }

    public function test_legacy_client_receives_a_chat_form_and_can_decline(): void
    {
        $init = $this->withToken($this->bearer)->postJson('/api/ai-connectors/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => ['elicitation' => ['form' => (object) []]]],
        ])->assertOk();
        $session = $init->headers->get('Mcp-Session-Id');
        $this->assertNotEmpty($session);
        $this->withHeader('Mcp-Session-Id', $session);
        $this->withHeader('MCP-Protocol-Version', '2025-11-25');
        $response = $this->postJson('/api/ai-connectors/mcp', [
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'meta_create_campaign', 'arguments' => ['account' => self::META, 'name' => 'Prueba']],
        ])->assertOk()->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\KeyWritten::class, function ($event) {
            if (preg_match('/^ai-mcp:elicitation:[0-9]+:[a-f0-9]{48}:([a-f0-9]{48})$/D', $event->key, $match)) {
                $this->postJson('/api/ai-connectors/mcp', [
                    'jsonrpc' => '2.0', 'id' => $match[1], 'result' => ['action' => 'decline'],
                ])->assertStatus(202);
            }
        });
        ob_start();
        $response->streamedContent();
        ob_end_clean();
        $this->assertDatabaseHas('ai_connector_changes', ['status' => 'cancelled']);
        Http::assertNothingSent();
    }

    public function test_snapshot_and_summary_remove_disallowed_content(): void
    {
        $dashboard = $this->mock(\App\Http\Services\GeneralLeads\GeneralLeadsDashboardService::class);
        $dashboard->shouldReceive('build')->twice()->andReturn([
            'header' => ['period' => 'semana'], 'summary' => ['total' => 3, 'missing_funnels' => ['Embudo']],
            'notes' => ['costs' => 'Nota de costos', 'history' => 'Nota de historial'],
        ]);
        $this->connector->update(['allowed_tools' => [AiConnector::TOOL_SNAPSHOT, AiConnector::TOOL_SUMMARY]]);
        $this->bearer = $this->issue(['general-leads:read']);
        foreach ([AiConnector::TOOL_SNAPSHOT, AiConnector::TOOL_SUMMARY] as $name) {
            $args = $name === AiConnector::TOOL_SNAPSHOT ? ['include_costs' => true] : [];
            $result = $this->action($name, $args)['structuredContent'];
            $this->assertSame(3, $result['summary']['total']);
            $this->assertArrayNotHasKey('missing_funnels', $result['summary']);
            foreach (['breakdowns', 'funnels', 'costs', 'notes'] as $key) {
                $this->assertArrayNotHasKey($key, $result);
            }
        }
    }

    public function test_changed_remote_budget_requires_a_new_confirmation(): void
    {
        $budget = 50000;
        Http::fake(function (Outgoing $request) use (&$budget) {
            return Http::response(str_contains($request->url(), '/act_') ? ['currency' => 'COP'] : [
                'id' => '42', 'name' => 'Campaña', 'account_id' => self::META, 'daily_budget' => (string) $budget,
            ]);
        });
        $args = ['account' => self::META, 'campaign_id' => '42', 'amount' => '70000'];
        $proposal = $this->action('meta_budget', $args);
        $budget = 55000;
        $this->assertTrue($this->action('meta_budget', $args, $proposal['requestState'])['isError']);
        $this->assertDatabaseHas('ai_connector_changes', ['status' => 'stale']);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST');
    }

    public function test_legacy_read_grant_cannot_gain_platform_tools_from_configuration(): void
    {
        $this->bearer = $this->issue(['general-leads:read']);
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $this->assertTrue($this->action('meta_create_campaign', ['account' => self::META, 'name' => 'Prueba'])['isError']);
        Http::assertNothingSent();
    }

    public function test_budget_for_a_resource_in_another_account_is_rejected_before_proposal(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '42', 'account_id' => '789', 'daily_budget' => '1000'])]);
        $result = $this->action('meta_budget', ['account' => self::META, 'campaign_id' => '42', 'amount' => '2000']);
        $this->assertTrue($result['isError']);
        $this->assertDatabaseCount('ai_connector_changes', 0);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST');
    }

    public function test_edit_permission_cannot_set_a_status_or_change_spend(): void
    {
        $bindings = $this->connector->platform_bindings;
        $bindings['meta']['tools'] = ['meta_edit_ad'];
        $this->connector->update(['platform_bindings' => $bindings]);
        $this->assertTrue($this->action('meta_edit_ad', ['account' => self::META, 'ad_id' => '55', 'creative_id' => '66', 'status' => 'ACTIVE'])['isError']);
        $this->assertTrue($this->action('meta_budget', ['account' => self::META, 'campaign_id' => '55', 'amount' => '50'])['isError']);
        Http::assertNothingSent();
    }

    public function test_expired_approval_cannot_create_a_campaign(): void
    {
        $args = ['account' => self::META, 'name' => 'Campaña'];
        $proposal = $this->action('meta_create_campaign', $args);
        $this->travel(6)->minutes();
        $this->assertTrue($this->action('meta_create_campaign', $args, $proposal['requestState'])['isError']);
        Http::assertNothingSent();
    }

    public function test_previous_snapshot_cache_cannot_restore_revoked_sections(): void
    {
        $cache = app(AiConnectorQueryCacheService::class);
        $this->connector->allowed_tools = [AiConnector::TOOL_SNAPSHOT, AiConnector::TOOL_FUNNELS];
        $cache->remember($this->connector, AiConnector::TOOL_SNAPSHOT, [], fn () => ['funnels' => ['datos']]);
        $this->connector->allowed_tools = [AiConnector::TOOL_SNAPSHOT];
        $result = $cache->remember($this->connector, AiConnector::TOOL_SNAPSHOT, [], fn () => []);
        $this->assertFalse($result['cache_hit']);
        $this->assertArrayNotHasKey('funnels', $result['payload']);
    }

    public function test_meta_attempts_are_scoped_filtered_paginated_and_redacted(): void
    {
        (require database_path('migrations/2025_09_23_204146_create_facebook_conversion_logs_table.php'))->up();
        $name = AiConnector::TOOL_META_DELIVERIES;
        $this->connector->update(['allowed_tools' => [$name], 'max_date_range_days' => 2]);
        $filters = ['from' => '2026-10-12', 'to' => '2026-10-13', 'lead_id' => 18, 'per_page' => 1];
        $this->bearer = $this->issue(['general-leads:read', 'meta:read']);
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $this->assertTrue($this->action($name, $filters)['isError']);
        $this->bearer = $this->issue([AiConnectorCredentialService::DELIVERY_SCOPES[$name]]);
        $this->assertSame([$name], array_column($this->rpc('tools/list')['tools'], 'name'));
        $this->assertTrue($this->action($name, $filters + ['customer_id' => 9])['isError']);
        $this->assertTrue($this->action($name, array_merge($filters, ['to' => '2026-10-14']))['isError']);
        $base = ['lead_id' => 18, 'customer_id' => 1, 'sent_at' => '2026-10-13 23:59:59',
            'request_payload' => '{"email":"private-value"}', 'client_ip' => '10.20.30.40',
            'error_message' => '{"error":{"code":190,"message":"private-value"}}'];
        foreach ([['id' => 1], ['id' => 2, 'success' => true], ['id' => 3, 'customer_id' => 9],
            ['id' => 4, 'lead_id' => 17], ['id' => 5, 'sent_at' => '2026-10-14 00:00:00']] as $row) {
            DB::table('facebook_conversion_logs')->insert($row + ['response_status' => 400] + $base);
        }
        $first = $this->action($name, $filters)['structuredContent'];
        $this->assertSame([2], array_column($first['records'], 'id'));
        $this->assertSame(2, $first['next_page']);
        $next = $this->action($name, $filters + ['page' => 2])['structuredContent'];
        $this->assertNull($next['next_page']);
        $this->assertSame('Respuesta HTTP 400, código de Meta 190.', $next['records'][0]['diagnostic']);
        $this->assertStringNotContainsString('private-value', json_encode($next));
        $this->assertArrayNotHasKey('client_ip', $next['records'][0]);
        $this->assertSame([1], array_column($this->action($name, $filters + ['result' => 'failed'])['structuredContent']['records'], 'id'));
        $this->assertDatabaseHas('ai_connector_query_logs', ['tool_name' => $name, 'status' => 'ok']);
        $this->connector->update(['allowed_tools' => []]);
        $this->assertTrue($this->action($name, $filters)['isError']);
        Http::assertNothingSent();
    }

    public function test_google_jobs_and_failure_log_are_distinct_and_scoped_to_the_customer(): void
    {
        Schema::create('leads', fn (Blueprint $table) => $table->id());
        foreach (['2026_04_29_090100_create_google_ads_conversion_jobs_table', '2026_04_29_090200_create_google_ads_failed_jobs_table'] as $file) {
            (require database_path("migrations/{$file}.php"))->up();
        }
        $name = AiConnector::TOOL_GOOGLE_DELIVERIES;
        $this->connector->update(['allowed_tools' => [$name]]);
        $this->bearer = $this->issue([AiConnectorCredentialService::DELIVERY_SCOPES[$name]]);
        $this->assertSame([$name], array_column($this->rpc('tools/list')['tools'], 'name'));
        $args = ['from' => '2026-10-12', 'to' => '2026-10-12'];
        DB::table('customers')->insert(['id' => 2, 'name' => 'Otro']);
        $jobs = DB::table('google_ads_conversion_jobs');
        $partialError = ['partialFailureError' => ['message' => 'private-value', 'details' => [
            ['errors' => [['errorCode' => ['conversionUploadError' => 'CLICK_NOT_FOUND']]]],
        ]]];
        foreach ([['id' => 1, 'success' => true], ['id' => 2, 'partial_failure' => true, 'response' => json_encode($partialError)],
            ['id' => 3, 'error_message' => 'El lead no tiene gclid, gbraid o wbraid.'],
            ['id' => 4, 'customer_id' => 2], ['id' => 5, 'payload' => 'private-value']] as $row) {
            $jobs->insert($row + ['customer_id' => 1, 'processed_at' => '2026-10-12 10:00:00', 'click_identifier_value' => 'private-value']);
        }
        DB::table('google_ads_failed_jobs')->insert([
            ['customer_id' => 1, 'failed_at' => '2026-10-12 11:00:00', 'exception' => 'private-value'],
            ['customer_id' => 2, 'failed_at' => '2026-10-12 11:00:00', 'exception' => 'private-value'],
        ]);
        $result = $this->action($name, $args)['structuredContent'];
        $this->assertSame(['failed', 'omitted', 'partial_failure', 'success'], array_column($result['records'], 'result'));
        $this->assertStringContainsString('CLICK_NOT_FOUND', $result['records'][2]['diagnostic']);
        $this->assertStringNotContainsString('private-value', json_encode($result));
        $this->assertSame([2], array_column($this->action($name, $args + ['result' => 'partial_failure'])['structuredContent']['records'], 'id'));
        $failures = $this->action($name, $args + ['record_type' => 'failures'])['structuredContent'];
        $this->assertSame([1], array_column($failures['records'], 'id'));
        $this->assertArrayNotHasKey('exception', $failures['records'][0]);
        $this->connector->update(['customer_id' => 2]);
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $this->assertTrue($this->action($name, $args)['isError']);
        // A missing customer never promotes the previous grant to all customers.
        $this->connector->update(['customer_id' => null]);
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $this->connector->update(['delivery_all_customers' => true]);
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $this->bearer = $this->issue([AiConnectorCredentialService::DELIVERY_SCOPES[$name]]);
        $this->assertContains('customer_id', $this->rpc('tools/list')['tools'][0]['inputSchema']['required']);
        $this->assertTrue($this->action($name, $args)['isError']);
        $this->assertSame([4], array_column($this->action($name, $args + ['customer_id' => 2])['structuredContent']['records'], 'id'));
        Http::assertNothingSent();
    }

    public function test_delivery_grants_require_the_leadsquality_permission_and_assigned_customer(): void
    {
        (require database_path('migrations/2026_11_04_000000_create_access_control_tables.php'))->up();
        (require database_path('migrations/2026_12_01_000000_add_ai_connector_conversion_read_permissions.php'))->up();
        $userId = DB::table('users')->insertGetId([]);
        $user = \App\Models\User::findOrFail($userId);
        $name = AiConnector::TOOL_META_DELIVERIES;
        $permissionId = DB::table('permissions')->where('name', AiConnector::DELIVERY_PERMISSIONS[$name])->value('id');
        DB::table('customer_user')->insert(['user_id' => $userId, 'customer_id' => 1]);
        $request = \Illuminate\Http\Request::create('/conectores-ia/1', 'PUT', [
            'name' => 'QA', 'is_active' => 1, 'allow_ad_metrics' => 0, 'customer_id' => 1,
            'max_requests_per_minute' => 20, 'max_requests_per_day' => 100, 'min_request_interval_seconds' => 0,
            'max_date_range_days' => 31, 'cache_ttl_seconds' => 0, 'access_token_ttl_minutes' => 60, 'allowed_tools' => [$name],
        ]);
        $request->setUserResolver(fn () => $user);
        $controller = app(\App\Http\Controllers\AiConnectors\AiConnectorController::class);
        try {
            $controller->update($request, $this->connector);
            $this->fail('El permiso web debe ser obligatorio.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $user->permissions()->attach($permissionId);
        $controller->update($request, $this->connector);
        $authorize = \Illuminate\Http\Request::create('/conectores-ia/oauth/authorize/approve', 'POST', [
            'response_type' => 'code', 'scope' => AiConnectorCredentialService::DELIVERY_SCOPES[$name],
            'client_id' => $this->connector->client_id, 'redirect_uri' => 'http://localhost/callback',
        ]);
        $authorize->setUserResolver(fn () => $user);
        $oauth = app(\App\Http\Controllers\AiConnectors\AiConnectorOAuthAuthorizeController::class);
        $redirect = $oauth->approve($authorize)->getTargetUrl();
        parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
        $credentials = ['client_id' => $this->connector->client_id, 'client_secret' => $this->connector->client_secret_encrypted];
        $url = '/api/ai-connectors/oauth/token';
        $token = $this->postJson($url, $credentials + ['grant_type' => 'authorization_code',
            'redirect_uri' => 'http://localhost/callback', 'code' => $query['code']])->assertOk()->json();
        $this->bearer = $this->postJson($url, $credentials + ['grant_type' => 'refresh_token',
            'refresh_token' => $token['refresh_token']])->assertOk()->json('access_token');
        $this->assertSame([$name], array_column($this->rpc('tools/list')['tools'], 'name'));
        $user->permissions()->detach($permissionId);
        $this->assertStringContainsString('error=access_denied', $oauth->approve($authorize)->getTargetUrl());
        $this->assertSame([], $this->rpc('tools/list')['tools']);
        $user->permissions()->attach($permissionId);
        DB::table('customer_user')->where('user_id', $userId)->delete();
        $this->assertTrue($this->action($name, ['from' => '2026-10-12', 'to' => '2026-10-12'])['isError']);
    }
}
