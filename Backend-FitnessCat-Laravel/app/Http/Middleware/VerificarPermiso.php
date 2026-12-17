<?php

namespace App\Http\Middleware;

use App\Modules\Personal\Models\Personal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarPermiso
{
    /**
     * Verifica que el personal autenticado tenga al menos uno de los permisos indicados.
     */
    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        /** @var Personal|null $personal */
        $personal = $request->attributes->get('personal_actual');

        if (! $personal) {
            return $this->denegar($request, 'No autenticado.', 401);
        }

        if ($permisos !== [] && ! $personal->tieneAlgunPermiso($permisos)) {
            return $this->denegar($request, 'No tienes permisos suficientes para esta acción.', 403);
        }

        return $next($request);
    }

    private function denegar(Request $request, string $mensaje, int $codigo): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $mensaje], $codigo);
        }

        abort($codigo, $mensaje);
    }
}
