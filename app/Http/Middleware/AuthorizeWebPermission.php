<?php

namespace App\Http\Middleware;

use App\Services\AccessControl\PermissionCatalog;
use App\Services\AccessControl\ConfigurationCatalog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeWebPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $routeName = $this->sourceRouteName($request);
        if (! $routeName) {
            abort(403, 'No se pudo validar el permiso de esta solicitud.');
        }

        if ($routeName === 'configuracion.index') {
            abort_unless(app(ConfigurationCatalog::class)->canAccessHub($user), 403);

            return $next($request);
        }

        if (preg_match('/^configuracion\.(usuarios|roles|permisos)(\.|$)/', $routeName)
            && ! $user->isSuperAdmin()
            && ! $user->roles()->where('slug', 'administrador')->exists()) {
            abort(403, 'La configuración de usuarios es exclusiva de Administradores y Superadministradores.');
        }

        $permission = app(PermissionCatalog::class)->forRouteName(
            $routeName,
            $request->method()
        );

        if ($permission && ! $user->hasPermission($permission)) {
            abort(403, 'No tienes permiso para realizar esta acción.');
        }
        if (! $permission && ! in_array($routeName, ['home', 'inicio'], true)
            && ! preg_match('/^(profile|verification\.|password\.confirm$|logout$)/', $routeName)) {
            abort(403, 'La ruta no tiene un permiso configurado.');
        }

        return $next($request);
    }

    /** Resolve the signed Livewire snapshot's originating page so each component call is reauthorized. */
    private function sourceRouteName(Request $request): ?string
    {
        $currentName = $request->route()?->getName();
        if ($currentName !== 'livewire.update') {
            return $currentName;
        }

        foreach ((array) $request->input('components', []) as $component) {
            $snapshot = $component['snapshot'] ?? null;
            $memo = is_string($snapshot) ? json_decode($snapshot, true)['memo'] ?? [] : [];
            $path = $memo['path'] ?? null;
            if (! is_string($path) || $path === '') {
                continue;
            }
            try {
                return Route::getRoutes()->match(Request::create('/'.ltrim($path, '/')))->getName();
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
