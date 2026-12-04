<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $modules = collect([
            [
                'title' => 'Leads',
                'description' => 'Consulta leads y revisa o reprocesa sus integraciones fallidas.',
                'route' => 'leads-module.index',
                'permission' => 'leadsya.leads_module.ver',
            ],
            [
                'title' => 'Gestión de leads',
                'description' => 'Gestiona el estado CRM y el valor de los leads.',
                'route' => 'lead-management.index',
                'permission' => 'leadsya.leads.ver',
            ],
            [
                'title' => 'Dashboard general',
                'description' => 'Consulta métricas y resultados de leads.',
                'route' => 'dashboard.general-leads',
                'permission' => 'leadsya.dashboard_general.ver',
            ],
            [
                'title' => 'Dashboard gerencial',
                'description' => 'Consulta los indicadores gerenciales de leads.',
                'route' => 'dashboard.gerencial-leads',
                'permission' => 'leadsya.dashboard_gerencial.ver',
            ],
            [
                'title' => 'Integraciones',
                'description' => 'Revisa las integraciones configuradas para tus clientes.',
                'route' => 'integrations.index',
                'permission' => 'leadsya.integraciones.ver',
            ],
        ])->filter(fn (array $module): bool => Route::has($module['route']) && $user->hasPermission($module['permission']))
            ->values();

        return view('home.index', compact('modules', 'user'));
    }
}
