<?php

namespace App\Http\Middleware;

use App\Models\Personal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ContextoOrganizacion
{
    public function handle(Request $request, Closure $next, string ...$rolesPermitidos): Response
    {
        $usuario = $request->user();

        if (! $usuario) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        $organizacionId = $request->header('X-Organizacion-Id');

        $query = Personal::query()
            ->with(['organizacion', 'sedes'])
            ->where('usuario_id', $usuario->id)
            ->whereNull('desactivado_en');

        if ($organizacionId !== null && $organizacionId !== '') {
            if (! ctype_digit((string) $organizacionId)) {
                return response()->json(['message' => 'El encabezado X-Organizacion-Id debe ser numérico.'], 422);
            }

            $personal = $query->where('organizacion_id', (int) $organizacionId)->first();

            if (! $personal) {
                return response()->json(['message' => 'No tienes acceso activo a esta organización.'], 403);
            }
        } else {
            $membresias = $query->get();

            if ($membresias->isEmpty()) {
                return response()->json(['message' => 'No tienes una organización activa asignada.'], 403);
            }

            if ($membresias->count() > 1) {
                return response()->json([
                    'message' => 'Perteneces a varias organizaciones; envía el encabezado X-Organizacion-Id.',
                ], 422);
            }

            $personal = $membresias->first();
        }

        if ($rolesPermitidos !== [] && ! in_array($personal->rol, $rolesPermitidos, true)) {
            return response()->json(['message' => 'No tienes permisos suficientes para esta acción.'], 403);
        }

        $request->attributes->set('personal_actual', $personal);
        $request->attributes->set('organizacion_actual_id', (int) $personal->organizacion_id);

        return $next($request);
    }
}
