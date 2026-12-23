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
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        if (! $organizacionId) {
            return $next($request);
        }

        $estado = $this->licenciaLocalService->estadoOrganizacion((int) $organizacionId);
        $request->attributes->set('estado_licencia', $estado);
        $request->attributes->set('estado_licencia_organizacion_id', (int) $organizacionId);

        if (empty($estado['modo_solo_lectura'])) {
            return $next($request);
        }

        if ($estado['estado'] === 'suspendida' && ! $request->routeIs('suscripcion.index', 'suscripcion.periodos', 'sedes.seleccionar') && ! ($request->isMethod('GET') && $request->is('api/suscripcion/contratos'))) {
            abort(403, 'Servicio suspendido. Consulta tu suscripción para reactivarlo.');
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $nombreRuta = $request->route()?->getName();
        if (is_string($nombreRuta) && in_array($nombreRuta, self::RUTAS_EXENTAS, true)) {
            return $next($request);
        }

        $mensaje = 'El servicio está en modo solo lectura. Renueva la suscripción o carga una licencia válida.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $mensaje], 403);
        }

        return back()->with('error', $mensaje);
    }
}
