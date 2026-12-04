<?php

namespace App\Services\AccessControl;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PermissionCatalog
{
    public const PREFIX = 'leadsya';

    /** Seed all route-level permissions using a stable lowercase identifier. */
    public function seed(): void
    {
        foreach (config('access_control.modules', []) as $module => $actions) {
            foreach ($actions as $action) {
                Permission::query()->firstOrCreate(
                    ['name' => self::PREFIX.'.'.$module.'.'.$action],
                    ['module' => self::PREFIX, 'resource' => $module, 'action' => $action]
                );
            }
        }
    }

    /** Return the first menu destination the user may open after sign-in. */
    public function landingRoute(User $user): ?string
    {
        $destinations = [
            'dashboard' => 'leadsya.dashboards.ver',
            'leads-module.index' => 'leadsya.leads_module.ver',
            'lead-management.index' => 'leadsya.leads.ver',
            'customers.index' => 'leadsya.clientes.ver',
            'meta.index' => 'leadsya.meta.ver',
            'google-ads.index' => 'leadsya.google_ads.ver',
            'advertising.index' => 'leadsya.gestion_publicitaria.ver',
            'reportes.index' => 'leadsya.reportes.ver',
            'presupuestos.index' => 'leadsya.presupuestos.ver',
            'integrations.index' => 'leadsya.integraciones.ver',
            'ai-connectors.index' => 'leadsya.conectores_ia.ver',
            'crmstates.index' => 'leadsya.estados_crm.ver',
            'pipelines.index' => 'leadsya.pipelines.ver',
            'integrationtypes.index' => 'leadsya.tipos_integracion.ver',
            'funnels.index' => 'leadsya.funnels.ver',
            'qualifications.index' => 'leadsya.calificaciones.ver',
            'sources.index' => 'leadsya.fuentes.ver',
            'platforms.index' => 'leadsya.plataformas.ver',
            'origins.index' => 'leadsya.origenes.ver',
            'geos.index' => 'leadsya.geografias.ver',
            'languages.index' => 'leadsya.idiomas.ver',
            'site-links.index' => 'leadsya.enlaces_sitio.ver',
            'campaign_objectives.index' => 'leadsya.objetivos_campana.ver',
            'currencies.index' => 'leadsya.divisas.ver',
        ];

        foreach ($destinations as $routeName => $permission) {
            if (Route::has($routeName) && $user->hasPermission($permission)) {
                return $routeName;
            }
        }

        return null;
    }

    public function forRouteName(?string $routeName, string $method): ?string
    {
        if (! $routeName) {
            return null;
        }
        foreach (['general', 'gerencial'] as $dashboard) {
            $base = 'dashboard.'.$dashboard.'-leads';
            if ($routeName === $base || $routeName === $base.'.list') {
                return self::PREFIX.'.dashboard_'.$dashboard.'.ver';
            }
            if ($routeName === $base.'.list.export') {
                return self::PREFIX.'.dashboard_'.$dashboard.'.exportar';
            }
        }
        if (str_starts_with($routeName, 'advertising.')) {
            $action = match ($routeName) {
                'advertising.index', 'advertising.show', 'advertising.alerts', 'advertising.alert-read', 'advertising.external' => 'ver',
                'advertising.create', 'advertising.store', 'advertising.meta-compose', 'advertising.meta-review', 'advertising.meta-confirm' => 'crear',
                'advertising.edit', 'advertising.update' => 'actualizar',
                'advertising.activate' => 'activar',
                'advertising.pause' => 'pausar',
                'advertising.remove' => 'eliminar',
                'advertising.audit' => 'auditoria',
                default => null,
            };

            return $action === null ? null : self::PREFIX.'.gestion_publicitaria.'.$action;
        }
        if (str_starts_with($routeName, 'reportes.inversion.cliente')) {
            return self::PREFIX.'.reportes_inversion_cliente.'.(str_contains($routeName, 'pdf') ? 'descargar_pdf' : 'ver');
        }
        if (str_starts_with($routeName, 'reportes.inversion.general')) {
            return self::PREFIX.'.reportes_inversion_general.'.(str_contains($routeName, 'pdf') ? 'descargar_pdf' : 'ver');
        }

        $parts = explode('.', $routeName);
        $root = array_shift($parts);
        $map = [
            'dashboard' => 'dashboards', 'lead-management' => 'leads', 'leads-module' => 'leads_module',
            'customers' => 'clientes', 'integrations' => 'integraciones',
            'ai-connectors' => 'conectores_ia', 'crmstates' => 'estados_crm',
            'integrationtypes' => 'tipos_integracion', 'qualifications' => 'calificaciones',
            'sources' => 'fuentes', 'origins' => 'origenes', 'platforms' => 'plataformas',
            'geos' => 'geografias', 'languages' => 'idiomas', 'site-links' => 'enlaces_sitio',
            'campaign_objectives' => 'objetivos_campana', 'currencies' => 'divisas',
            'generate-url' => 'generador_url',
            'google-ads' => 'google_ads', 'google-analytics' => 'reportes_trafico_pagina', 'meta' => 'meta', 'funnels' => 'funnels',
            'reportes' => 'reportes',
            'presupuestos' => 'presupuestos',
            'pipelines' => 'pipelines', 'alerts' => 'alertas', 'metric-monitors' => 'monitores_metricas',
            'configuracion' => 'usuarios',
        ];

        if ($root === 'configuracion' && isset($parts[0])) {
            $map = ['usuarios' => 'usuarios', 'roles' => 'roles', 'permisos' => 'permisos'];
            $root = array_shift($parts);
        }
        $resource = $map[$root] ?? null;
        if (! $resource) {
            return null;
        }

        if (in_array($root, ['meta', 'google-ads'], true)
            && isset($parts[0])
            && ! in_array($parts[0], ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'], true)) {
            $resource = ($root === 'meta' ? 'meta_' : 'google_ads_').Str::snake($parts[0]);
        }
        foreach ([
            'meta.ad-accounts.status-history' => 'meta_ad_account_status_history',
            'meta.ad-accounts.subscription-jobs' => 'meta_ad_account_subscription_jobs',
            'meta.whatsapps.subscription-jobs' => 'meta_whatsapp_subscription_jobs',
            'meta.pages.subscription-jobs' => 'meta_page_subscription_jobs',
        ] as $prefix => $mappedResource) {
            if (str_starts_with($routeName, $prefix)) {
                $resource = $mappedResource;
                break;
            }
        }

        $tail = $parts;
        $last = (string) end($tail);
        $action = match (true) {
            str_starts_with($routeName, 'leads-module.batch.process') => 'procesar_lote',
            str_contains($routeName, 'reprocess-integration') => 'reprocesar_integracion',
            str_contains($routeName, 'export') => 'exportar',
            str_contains($routeName, 'crm-state') => 'cambiar_estado',
            str_contains($routeName, 'value') => 'cambiar_valor',
            in_array($last, ['create'], true), $method === 'POST' && in_array($last, ['store'], true) => 'crear',
            in_array($last, ['edit', 'update'], true), in_array($method, ['PUT', 'PATCH'], true) => 'actualizar',
            in_array($last, ['destroy', 'delete'], true), $method === 'DELETE' => 'eliminar',
            str_contains($routeName, 'sync'), str_contains($routeName, 'scan') => 'sincronizar',
            str_contains($routeName, 'retry') => 'reintentar',
            str_contains($routeName, 'reveal') => 'revelar',
            str_contains($routeName, 'refresh') => 'refrescar',
            str_contains($routeName, 'rotate') => 'rotar_secreto',
            str_contains($routeName, 'release') => 'liberar',
            str_contains($routeName, 'authorize') => 'autorizar',
            str_contains($routeName, 'reorder') => 'ordenar',
            default => 'ver',
        };

        return self::PREFIX.'.'.$resource.'.'.$action;
    }
}
