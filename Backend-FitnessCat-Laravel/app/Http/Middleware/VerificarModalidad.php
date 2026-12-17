<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe rutas exclusivas de una modalidad de despliegue (local vs nube).
 */
class VerificarModalidad
{
    public function handle(Request $request, Closure $next, string $modalidadEsperada): Response
    {
        if (config('fitnesscat.modalidad') !== $modalidadEsperada) {
            abort(404);
        }

        return $next($request);
    }
}
