<?php

namespace App\Http\Middleware;

use App\Services\PlanComercialService;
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
            return response()->json(['message' => 'Organización no resuelta.'], 403);
        }

        foreach ($funciones as $funcion) {
            if (! $this->planComercial->tieneFuncion((int) $organizacionId, $funcion)) {
                return response()->json([
                    'message' => "Tu plan comercial actual no incluye la funcionalidad requerida ({$funcion}).",
                ], 403);
            }
        }

        return $next($request);
    }
}
