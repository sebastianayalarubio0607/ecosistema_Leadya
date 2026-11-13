<?php

namespace App\Services\AccessControl;

use App\Models\User;
use Illuminate\Support\Collection;

/** Shared menu catalog keeps the configuration hub, sidebar, and authorization aligned. */
class ConfigurationCatalog
{
    /** @return array<int, array{title:string,description:string,route:string,permission:string,icon:string}> */
    public function sections(): array
    {
        return [
            ['title' => 'Usuarios', 'description' => 'Administra usuarios, roles, permisos y accesos a clientes.', 'route' => 'configuracion.usuarios.index', 'permission' => 'leadsya.usuarios.ver', 'icon' => 'users'],
            ['title' => 'Divisas', 'description' => 'Configura las monedas disponibles en la plataforma.', 'route' => 'currencies.index', 'permission' => 'leadsya.divisas.ver', 'icon' => 'currency'],
            ['title' => 'Objetivos de campaña', 'description' => 'Administra los objetivos utilizados por las campañas.', 'route' => 'campaign_objectives.index', 'permission' => 'leadsya.objetivos_campana.ver', 'icon' => 'target'],
            ['title' => 'Enlaces del sitio', 'description' => 'Gestiona los enlaces de sitio disponibles.', 'route' => 'site-links.index', 'permission' => 'leadsya.enlaces_sitio.ver', 'icon' => 'link'],
            ['title' => 'Idiomas', 'description' => 'Configura los idiomas disponibles.', 'route' => 'languages.index', 'permission' => 'leadsya.idiomas.ver', 'icon' => 'language'],
            ['title' => 'Geografías', 'description' => 'Administra las ubicaciones geográficas.', 'route' => 'geos.index', 'permission' => 'leadsya.geografias.ver', 'icon' => 'globe'],
            ['title' => 'Orígenes', 'description' => 'Gestiona los orígenes de los registros.', 'route' => 'origins.index', 'permission' => 'leadsya.origenes.ver', 'icon' => 'origin'],
            ['title' => 'Plataformas', 'description' => 'Administra las plataformas de integración y campañas.', 'route' => 'platforms.index', 'permission' => 'leadsya.plataformas.ver', 'icon' => 'platform'],
            ['title' => 'Fuentes', 'description' => 'Gestiona las fuentes de adquisición de leads.', 'route' => 'sources.index', 'permission' => 'leadsya.fuentes.ver', 'icon' => 'source'],
            ['title' => 'Calificaciones', 'description' => 'Configura las calificaciones disponibles para leads.', 'route' => 'qualifications.index', 'permission' => 'leadsya.calificaciones.ver', 'icon' => 'tag'],
            ['title' => 'Embudo de ventas', 'description' => 'Administra los funnels y sus etapas.', 'route' => 'funnels.index', 'permission' => 'leadsya.funnels.ver', 'icon' => 'funnel'],
            ['title' => 'Tipos de integración', 'description' => 'Configura los tipos de integración de la plataforma.', 'route' => 'integrationtypes.index', 'permission' => 'leadsya.tipos_integracion.ver', 'icon' => 'puzzle'],
            ['title' => 'Conectores IA', 'description' => 'Gestiona los conectores de inteligencia artificial.', 'route' => 'ai-connectors.index', 'permission' => 'leadsya.conectores_ia.ver', 'icon' => 'spark'],
        ];
    }

    public function visibleSections(User $user): Collection
    {
        $isConfigurationAdmin = $user->isSuperAdmin()
            || $user->roles()->where('slug', 'administrador')->exists();

        return collect($this->sections())
            ->filter(fn (array $section) => $user->hasPermission($section['permission'])
                && ($section['route'] !== 'configuracion.usuarios.index' || $isConfigurationAdmin))
            ->values();
    }

    public function canAccessHub(User $user): bool
    {
        return $this->visibleSections($user)->isNotEmpty();
    }
}
