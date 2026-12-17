<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\Services\ReporteVentasService;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Support\Dinero;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteWebController extends Controller
{
    public function __construct(private readonly ReporteVentasService $reporteVentasService) {}

    public function ventas(Request $request): View|Response
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarPermiso($request, 'ingresos.ver');

        $contexto = $this->resolverContextoReporte($request, $organizacionId, $personalActual);
        if ($contexto instanceof Response) {
            return $contexto;
        }

        $incluyeDetallados = $this->planTieneFuncion($request, 'reportes_detallados');
        $puedeExportar = $this->planTieneFuncion($request, 'exportacion');
        $moneda = $personalActual->organizacion?->moneda ?? config('fitnesscat.moneda', 'PEN');

        $reporte = $this->reporteVentasService->generarReporte(
            $organizacionId,
            $contexto['sede_id'],
            $contexto['sedes_restringidas'],
            $contexto['desde'],
            $contexto['hasta'],
            $incluyeDetallados,
            $contexto['metodo'],
        );

        $ventas = $this->reporteVentasService->listarVentasDetalladas(
            $organizacionId,
            $contexto['sede_id'],
            $contexto['sedes_restringidas'],
            $contexto['desde'],
            $contexto['hasta'],
            $contexto['metodo'],
            20,
        );

        return view('reportes.ventas', [
            'reporte' => $reporte,
            'ventas' => $ventas,
            'sedes' => $contexto['sedes'],
            'metodos' => $this->reporteVentasService->metodosPagoDisponibles($organizacionId),
            'filtros' => [
                'desde' => $contexto['desde'],
                'hasta' => $contexto['hasta'],
                'sede_id' => $contexto['sede_filtro'],
                'metodo' => $contexto['metodo'] ?? '',
            ],
            'incluyeDetallados' => $incluyeDetallados,
            'incluyeConsolidados' => $contexto['incluye_consolidados'],
            'puedeExportar' => $puedeExportar,
            'moneda' => $moneda,
            'totalSedes' => $contexto['total_sedes'],
        ]);
    }

    public function exportarVentasCsv(Request $request): StreamedResponse|Response
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarPermiso($request, 'ingresos.ver');

        $contexto = $this->resolverContextoReporte($request, $organizacionId, $personalActual);
        if ($contexto instanceof Response) {
            return $contexto;
        }

        $ventas = $this->reporteVentasService->ventasParaExportar(
            $organizacionId,
            $contexto['sede_id'],
            $contexto['sedes_restringidas'],
            $contexto['desde'],
            $contexto['hasta'],
            $contexto['metodo'],
        );

        $moneda = $personalActual->organizacion?->moneda ?? config('fitnesscat.moneda', 'PEN');
        $nombreArchivo = sprintf('reporte-ventas-%s-a-%s.csv', $contexto['desde'], $contexto['hasta']);

        return response()->streamDownload(static function () use ($ventas, $moneda): void {
            $salida = fopen('php://output', 'w');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Ticket', 'Fecha', 'Sede', 'Punto de venta', 'Cajero', 'Cliente', 'Método de pago', 'Ítems', 'Moneda', 'Total']);

            foreach ($ventas as $venta) {
                $metodos = $venta->pagos->pluck('metodo')->filter()->unique()->implode(' / ');
                fputcsv($salida, [
                    '#'.$venta->id,
                    Carbon::parse($venta->vendido_en)->timezone(self::ZONA_HORARIA_NEGOCIO)->format('d/m/Y H:i'),
                    $venta->sede?->nombre ?? '—',
                    $venta->puntoVenta?->nombre ?? '—',
                    $venta->personal?->usuario?->nombre ?? '—',
                    $venta->socio?->nombre_completo ?? 'Público general',
                    $metodos !== '' ? $metodos : 'Pendiente',
                    (int) $venta->detalles->sum('cantidad'),
                    $moneda,
                    Dinero::formato((int) $venta->total_centimos, $moneda),
                ]);
            }

            fclose($salida);
        }, $nombreArchivo, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return Response|array{
     *     desde: string,
     *     hasta: string,
     *     sede_id: ?int,
     *     sede_filtro: string,
     *     sedes_restringidas: ?array<int, int>,
     *     metodo: ?string,
     *     sedes: Collection<int, Sede>,
     *     incluye_consolidados: bool,
     *     total_sedes: int,
     * }
     */
    private function resolverContextoReporte(Request $request, int $organizacionId, Personal $personalActual): Response|array
    {
        $sedeInput = $request->input('sede_id');
        if ($sedeInput === 'consolidado') {
            $request->merge(['sede_id' => null]);
        }

        $data = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'metodo' => ['nullable', 'string', 'max:60'],
        ]);

        $desde = $data['desde'] ?? now(self::ZONA_HORARIA_NEGOCIO)->startOfMonth()->toDateString();
        $hasta = $data['hasta'] ?? $this->hoyLima();
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect())
            ->filter(static fn (Sede $sede): bool => $personalActual->tienePermiso('ingresos.ver', (int) $sede->id))
            ->values();

        $totalSedes = Sede::where('organizacion_id', $organizacionId)->count();
        $incluyeConsolidados = $this->planTieneFuncion($request, 'informes_consolidados');

        $sedeId = isset($data['sede_id']) ? (int) $data['sede_id'] : null;

        if ($sedeId !== null) {
            $this->autorizarPermiso($request, 'ingresos.ver', $sedeId);
            $sedeFiltro = (string) $sedeId;
        } else {
            if ($sedeInput === 'consolidado' && $totalSedes > 1 && $personalActual->tieneAccesoATodasLasSedes() && ! $incluyeConsolidados) {
                return response()->view('errors.plan-requerido', [
                    'mensaje' => 'Los reportes consolidados entre múltiples sedes requieren el plan Profesional Cloud.',
                    'funcion' => 'informes_consolidados',
                ], 403);
            }

            if ($sedeInput === null && $totalSedes > 1 && $personalActual->tieneAccesoATodasLasSedes() && ! $incluyeConsolidados) {
                $sedeActiva = $request->attributes->get('sede_activa_id') ?? $sedesDisponibles->first()?->id;
                $sedeId = $sedeActiva ? (int) $sedeActiva : null;
                $sedeFiltro = $sedeId !== null ? (string) $sedeId : '';
            } else {
                $sedeFiltro = $totalSedes > 1 ? 'consolidado' : '';
            }
        }

        $sedesRestringidas = $sedeId === null
            ? $personalActual->sedeIdsConPermiso('ingresos.ver')
            : null;

        $metodo = isset($data['metodo']) && trim((string) $data['metodo']) !== ''
            ? trim((string) $data['metodo'])
            : null;

        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'sede_id' => $sedeId,
            'sede_filtro' => $sedeFiltro,
            'sedes_restringidas' => $sedesRestringidas,
            'metodo' => $metodo,
            'sedes' => $sedesDisponibles,
            'incluye_consolidados' => $incluyeConsolidados,
            'total_sedes' => $totalSedes,
        ];
    }
}
