<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\Services\DashboardService;
use App\Modules\Dashboard\Services\ReporteVentasService;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardReporteController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly ReporteVentasService $reporteVentasService,
    ) {}

    public function resumen(Request $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $sedeId = $request->filled('sede_id') ? $request->integer('sede_id') : null;
        $hoy = $this->hoyLima();

        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        return response()->json($this->dashboardService->resumen(
            $organizacionId,
            $personalActual,
            $sedeId,
            $this->planTieneFuncion($request, 'bajo_inventario'),
            $hoy,
        ));
    }

    public function reporteVentas(Request $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarPermiso($request, 'ingresos.ver');

        $data = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'metodo' => ['nullable', 'string', 'max:60'],
        ]);

        $desde = $data['desde'] ?? now(self::ZONA_HORARIA_NEGOCIO)->startOfMonth()->toDateString();
        $hasta = $data['hasta'] ?? $this->hoyLima();
        $sedeId = isset($data['sede_id']) ? (int) $data['sede_id'] : null;

        if ($sedeId !== null) {
            $this->autorizarPermiso($request, 'ingresos.ver', $sedeId);
        } else {
            // Reportes consolidados entre múltiples sedes requieren plan Profesional Cloud (`informes_consolidados`).
            $totalSedes = Sede::where('organizacion_id', $organizacionId)->count();
            if ($totalSedes > 1 && $personalActual->tieneAccesoATodasLasSedes()) {
                $this->autorizarFuncionPlan(
                    $request,
                    'informes_consolidados',
                    'Los reportes consolidados entre múltiples sedes requieren el plan Profesional Cloud.'
                );
            }
        }

        $sedesRestringidas = $sedeId === null
            ? $personalActual->sedeIdsConPermiso('ingresos.ver')
            : null;

        return response()->json($this->reporteVentasService->generarReporte(
            $organizacionId,
            $sedeId,
            $sedesRestringidas,
            $desde,
            $hasta,
            $this->planTieneFuncion($request, 'reportes_detallados'),
            $data['metodo'] ?? null,
        ));
    }
}
