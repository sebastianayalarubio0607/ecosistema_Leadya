<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // This migration may be retried after a partial MySQL ALTER TABLE.
        // Only add missing cache columns so existing credential data is preserved.
        if (! Schema::hasColumn('google_ads_credentials', 'google_analytics_access_token')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->longText('google_analytics_access_token')->nullable();
            });
        }

        if (! Schema::hasColumn('google_ads_credentials', 'google_analytics_access_token_expires_at')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->timestamp('google_analytics_access_token_expires_at')->nullable();
            });
        }

        // Keep this explicit name under MySQL's 64-character identifier limit.
        if (! Schema::hasIndex('google_ads_credentials', 'ga_cred_ga_token_exp_idx')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->index('google_analytics_access_token_expires_at', 'ga_cred_ga_token_exp_idx');
            });
        }

        if (! Schema::hasColumn('google_ads_credentials', 'google_analytics_last_synced_at')) {
            Schema::table('google_ads_credentials', function (Blueprint $table): void {
                $table->timestamp('google_analytics_last_synced_at')->nullable();
            });
        }

        Schema::create('google_analytics_properties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('google_property_id', 32)->unique();
            $table->string('google_account_id', 32)->nullable()->index();
            $table->string('display_name');
            $table->string('currency_code', 3)->nullable();
            $table->string('time_zone', 64)->nullable();
            $table->string('parent_account_name')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('google_tag_manager_containers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('google_container_id', 32)->unique();
            $table->string('google_account_id', 32)->index();
            $table->string('display_name');
            $table->string('public_container_id', 64)->nullable();
            $table->json('domains')->nullable();
            $table->string('usage_context', 32)->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });

        if (Schema::hasTable('permissions')) {
            foreach ([
                ['name' => 'leadsya.reportes_trafico_pagina.ver', 'resource' => 'reportes_trafico_pagina', 'action' => 'ver', 'description' => 'Consultar el reporte de tráfico de página.'],
                ['name' => 'leadsya.google_ads_analytics_assets.ver', 'resource' => 'google_ads_analytics_assets', 'action' => 'ver', 'description' => 'Ver propiedades de Google Analytics y contenedores de Tag Manager.'],
                ['name' => 'leadsya.google_ads_analytics_assets.sincronizar', 'resource' => 'google_ads_analytics_assets', 'action' => 'sincronizar', 'description' => 'Sincronizar propiedades de Analytics y contenedores de Tag Manager.'],
                ['name' => 'leadsya.google_ads_analytics_assets.actualizar', 'resource' => 'google_ads_analytics_assets', 'action' => 'actualizar', 'description' => 'Asignar propiedades y contenedores a clientes.'],
            ] as $permission) {
                DB::table('permissions')->updateOrInsert(
                    ['name' => $permission['name']],
                    [
                    'module' => 'leadsya',
                    'resource' => $permission['resource'],
                    'action' => $permission['action'],
                    'description' => $permission['description'],
                    'created_at' => now(),
                    'updated_at' => now(),
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('google_tag_manager_containers');
        Schema::dropIfExists('google_analytics_properties');
        Schema::table('google_ads_credentials', function (Blueprint $table): void {
            $table->dropIndex('ga_cred_ga_token_exp_idx');
            $table->dropColumn([
                'google_analytics_access_token',
                'google_analytics_access_token_expires_at',
                'google_analytics_last_synced_at',
            ]);
        });
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->whereIn('name', [
                'leadsya.reportes_trafico_pagina.ver',
                'leadsya.google_ads_analytics_assets.ver',
                'leadsya.google_ads_analytics_assets.sincronizar',
                'leadsya.google_ads_analytics_assets.actualizar',
            ])->delete();
        }
    }
};
