<?php

namespace App\Http\Middleware;

use App\Modules\Personal\Models\Personal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ContextoOrganizacion
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario) {
            return $this->fallo($request, 'No autenticado.', 401, 'login');
        }

        // API: encabezado X-Organizacion-Id. Web: organización elegida y guardada en sesión.
        $organizacionId = $request->header('X-Organizacion-Id');

        if (($organizacionId === null || $organizacionId === '') && $request->hasSession()) {
            $organizacionId = $request->session()->get('organizacion_id');
        }

        $query = Personal::query()
            ->with([
                'organizacion.sedes',
                'sedes',
                'asignacionesRoles.rol.permisos',
                'asignacionesRoles.sede',
                'asignacionesRoles.area',
            ])
            ->where('usuario_id', $usuario->id)
            ->whereNull('desactivado_en');

        if ($organizacionId !== null && $organizacionId !== '') {
            if (! ctype_digit((string) $organizacionId)) {
                return $this->fallo($request, 'El encabezado X-Organizacion-Id debe ser numérico.', 422);
            }

            $personal = $query->where('organizacion_id', (int) $organizacionId)->first();

            if (! $personal) {
                if ($request->hasSession()) {
                    $request->session()->forget(['organizacion_id', 'sede_activa_id']);
                }

                return $this->fallo($request, 'No tienes acceso activo a esta organización.', 403, 'organizaciones.seleccionar');
            }
        } else {
            $membresias = $query->get();

            if ($membresias->isEmpty()) {
                return $this->fallo($request, 'No tienes una organización activa asignada.', 403);
            }

            if ($membresias->count() > 1) {
                return $this->fallo(
                    $request,
                    'Perteneces a varias organizaciones; envía el encabezado X-Organizacion-Id.',
                    422,
                    'organizaciones.seleccionar',
                );
            }

            $personal = $membresias->first();
        }

        $request->attributes->set('personal_actual', $personal);
        $request->attributes->set('organizacion_actual_id', (int) $personal->organizacion_id);

        $sedesDisponibles = $personal->tieneAccesoATodasLasSedes()
            ? $personal->organizacion->sedes
            : $personal->sedes;

        $sedeActivaId = $request->hasSession() ? $request->session()->get('sede_activa_id') : null;
        if ($sedeActivaId !== null) {
            $sedeActivaId = (int) $sedeActivaId;
            if (! $sedesDisponibles->contains('id', $sedeActivaId)) {
                $sedeActivaId = null;
                if ($request->hasSession()) {
                    $request->session()->forget('sede_activa_id');
                }
            }
        }

        if ($sedeActivaId === null && ! $personal->tieneAccesoATodasLasSedes() && $sedesDisponibles->isNotEmpty()) {
            $sedeActivaId = (int) $sedesDisponibles->first()->id;
            if ($request->hasSession()) {
                $request->session()->put('sede_activa_id', $sedeActivaId);
            }
        }

        $request->attributes->set('sede_activa_id', $sedeActivaId);
        $request->attributes->set('sedes_disponibles', $sedesDisponibles);

        return $next($request);
    }

    /**
     * JSON para la API; redirección (si se indica) o error HTML para la web.
     */
    private function fallo(Request $request, string $mensaje, int $codigo, ?string $rutaWeb = null): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $mensaje], $codigo);
        }

        if ($rutaWeb !== null) {
            return redirect()->route($rutaWeb)->with('error', $mensaje);
        }

        abort($codigo, $mensaje);
    }
}
