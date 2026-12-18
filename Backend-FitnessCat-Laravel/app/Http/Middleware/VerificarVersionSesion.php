<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerificarVersionSesion
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $usuario = $guard->user();
        if ($usuario && $request->session()->get('version_sesion', 0) !== (int) $usuario->version_sesion) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->routeIs('password.reset', 'password.request', 'password.email', 'invitaciones.consulta', 'login', 'login.post')) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'La sesión ha caducado.'], 401);
            }

            return redirect()->route('login')->withErrors(['correo' => 'La sesión ha caducado. Vuelve a iniciar sesión.']);
        }

        return $next($request);
    }
}
