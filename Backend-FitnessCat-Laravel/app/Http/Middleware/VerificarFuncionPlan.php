<?php

namespace App\Http\Middleware;

use App\Modules\Membresias\Services\PlanComercialService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarFuncionPlan
{
    public function __construct(private readonly PlanComercialService $planComercial) {}

    /**
     * Verifica que el plan comercial activo de la organización incluya la(s) función(es) requerida(s).
     */
    public function handle(Request $request, Closure $next, string ...$funciones): Response
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        if (! $organizacionId) {
            return $this->denegar($request, 'Organización no resuelta.');
        }

        foreach ($funciones as $funcion) {
            if (! $this->planComercial->tieneFuncion((int) $organizacionId, $funcion)) {
                return $this->denegar(
                    $request,
                    "Tu plan comercial actual no incluye la funcionalidad requerida ({$funcion}).",
                    $funcion,
                );
            }
        }

        return $next($request);
    }

    private function denegar(Request $request, string $mensaje, ?string $funcion = null): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $mensaje], 403);
        }

        return response()->view('errors.plan-requerido', [
            'mensaje' => $mensaje,
            'funcion' => $funcion,
        ], 403);
    }
}
