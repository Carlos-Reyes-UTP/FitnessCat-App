<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerificarPersonalActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->personalActivo()->exists()) {
            return $next($request);
        }

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'No tienes una organización activa asignada.'], 401);
        }

        return redirect()->route('login')->withErrors(['correo' => 'No tienes una organización activa asignada.']);
    }
}
