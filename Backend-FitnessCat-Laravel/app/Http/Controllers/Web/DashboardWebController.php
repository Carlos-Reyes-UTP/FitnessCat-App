<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Acceso\Services\AccesoService;
use App\Modules\Dashboard\Services\DashboardService;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardWebController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly AccesoService $accesoService,
    ) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $sedeActivaId = $request->attributes->get('sede_activa_id');
        $sedeId = $sedeActivaId !== null ? (int) $sedeActivaId : null;
        $hoy = $this->hoyLima();

        $resumen = $this->dashboardService->resumenWeb(
            $organizacionId,
            $personalActual,
            $sedeId,
            $this->planTieneFuncion($request, 'bajo_inventario'),
            $hoy,
        );

        $productosRapidos = $this->planTieneFuncion($request, 'ventas')
            ? Producto::where('organizacion_id', $organizacionId)
                ->whereNull('retirado_en')
                ->orderBy('nombre')
                ->limit(12)
                ->get(['id', 'nombre', 'sku', 'precio_centimos'])
            : collect();

        return view('dashboard', [
            'resumen' => $resumen,
            'productosRapidos' => $productosRapidos,
        ]);
    }

    public function checkinRapido(Request $request): RedirectResponse
    {
        $this->autorizarPermiso($request, 'accesos.registrar');
        $this->autorizarFuncionPlan($request, 'acceso');

        $data = $request->validate([
            'clave_solicitud' => ['nullable', 'string', 'max:120'],

            'busqueda' => ['required', 'string', 'max:100'],
        ]);

        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $sedeActivaId = $request->attributes->get('sede_activa_id');

        if ($sedeActivaId === null) {
            $sedesPermitidas = $personalActual->tieneAccesoATodasLasSedes()
                ? $personalActual->organizacion->sedes
                : $personalActual->sedes;
            $sedeActivaId = $sedesPermitidas->first()?->id;
        }

        if ($sedeActivaId === null) {
            return back()->with('error', 'No hay una sede activa seleccionada para registrar el acceso.');
        }

        $res = $this->accesoService->registrarPorBusqueda(
            $personalActual,
            (int) $sedeActivaId,
            $data['busqueda'],
            $data['clave_solicitud'] ?? null,

        );

        if (! $res['encontrado']) {
            return back()->with('error', $res['mensaje']);
        }

        $registro = $res['registro'];
        $socio = $registro->socio;

        if ($registro->resultado === 'permitido') {
            return back()->with('exito', "Acceso PERMITIDO · {$socio->nombre_completo} ({$socio->numero_socio}).");
        }

        return back()->with('error', "Acceso RECHAZADO · {$socio->nombre_completo}: {$registro->motivo}.");
    }
}
