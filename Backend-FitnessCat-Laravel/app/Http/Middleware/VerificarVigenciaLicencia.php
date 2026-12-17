<?php

namespace App\Http\Middleware;

use App\Modules\Membresias\Services\LicenciaLocalService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expone el estado de la licencia local en el request y aplica modo solo lectura
 * cuando la licencia local ha vencido o es inválida (sin bloquear consultas GET).
 */
class VerificarVigenciaLicencia
{
    private const RUTAS_EXENTAS = [
        'licencia.activar',
        'sedes.seleccionar',
        'organizaciones.guardar',
        'logout',
    ];

    public function __construct(private readonly LicenciaLocalService $licenciaLocalService) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (config('fitnesscat.modalidad') !== 'local') {
            return $next($request);
        }

        $organizacionId = $request->attributes->get('organizacion_actual_id');
        if (! $organizacionId) {
            return $next($request);
        }

        $estado = $this->licenciaLocalService->estadoOrganizacion((int) $organizacionId);
        $request->attributes->set('estado_licencia', $estado);

        if (empty($estado['modo_solo_lectura'])) {
            return $next($request);
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $nombreRuta = $request->route()?->getName();
        if (is_string($nombreRuta) && in_array($nombreRuta, self::RUTAS_EXENTAS, true)) {
            return $next($request);
        }

        $mensaje = 'Licencia local vencida: el sistema está en modo solo lectura. Carga una licencia renovada para registrar cambios.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $mensaje], 403);
        }

        return back()->withInput()->with('error', $mensaje);
    }
}
