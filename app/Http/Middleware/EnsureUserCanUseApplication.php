<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanUseApplication
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $sessionVersion = $request->session()->get('auth.session_version');
        if ($sessionVersion === null) {
            // Existing authenticated sessions receive the current version once during rollout.
            $request->session()->put('auth.session_version', (int) $user->session_version);
        }
        $sessionRevoked = $sessionVersion !== null && (int) $sessionVersion !== (int) $user->session_version;

        if ($user->estado_logueo !== 'activo' || ! $user->estado_suscripcion || $sessionRevoked) {
            // Revoke all remembered and database-backed sessions before ending this request.
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            Auth::guard('web')->logout();
            Session::invalidate();
            Session::regenerateToken();

            return redirect()->route('login')->withErrors([
                'form.email' => $user->estado_logueo !== 'activo'
                    ? 'La cuenta está bloqueada. Restablece tu contraseña para volver a ingresar.'
                    : (! $user->estado_suscripcion
                        ? 'La suscripción está desactivada. Contacta al administrador.'
                        : 'La sesión fue cerrada por un cambio de seguridad. Ingresa nuevamente.'),
            ]);
        }

        return $next($request);
    }
}
