<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Existencia;
use App\Models\Membresia;
use App\Models\Personal;
use App\Models\RegistroAcceso;
use App\Models\Sede;
use App\Models\Socio;
use App\Models\TurnoCaja;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardReporteController extends Controller
{
    public function resumen(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $sedeId = $request->filled('sede_id') ? $request->integer('sede_id') : null;
        $hoy = $this->hoyLima();

        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        $sedesRestringidas = $sedeId === null && ! $personalActual->tieneAccesoATodasLasSedes()
            ? $personalActual->sedeIdsPermitidas()
            : null;

        $filtrarSede = static function ($query) use ($sedeId, $sedesRestringidas): void {
            if ($sedeId !== null) {
                $query->where('sede_id', $sedeId);
            } elseif ($sedesRestringidas !== null) {
                $query->whereIn('sede_id', $sedesRestringidas);
            }
        };

        $sociosActivos = Socio::where('organizacion_id', $organizacionId)
            ->whereNull('desactivado_en')
            ->count();

        $membresiasVigentes = Membresia::where('organizacion_id', $organizacionId)
            ->whereNull('cancelado_en')
            ->where('fecha_inicio', '<=', $hoy)
            ->where('fin_exclusivo', '>', $hoy)
            ->tap($filtrarSede)
            ->count();

        $accesosHoy = RegistroAcceso::where('organizacion_id', $organizacionId)
            ->whereDate('ocurrido_en', $hoy)
            ->tap($filtrarSede)
            ->selectRaw("count(*) filter (where resultado = 'permitido') as permitidos, count(*) filter (where resultado = 'rechazado') as rechazados")
            ->first();

        $turnosAbiertos = TurnoCaja::where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap($filtrarSede)
            ->count();

        $ventasHoy = Venta::where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->whereDate('vendido_en', $hoy)
            ->tap($filtrarSede)
            ->selectRaw('count(*) as cantidad, coalesce(sum(total_centimos), 0) as total_centimos')
            ->first();

        // Alertas de stock mínimo solo disponibles a partir del plan Plus (`bajo_inventario`).
        $existenciasBajoMinimo = $this->planTieneFuncion($request, 'bajo_inventario')
            ? Existencia::with(['producto', 'almacen', 'sede'])
                ->where('organizacion_id', $organizacionId)
                ->whereColumn('cantidad', '<=', 'minimo')
                ->tap($filtrarSede)
                ->orderBy('cantidad')
                ->limit(10)
                ->get()
            : [];

        return response()->json([
            'fecha' => $hoy,
            'socios_activos' => $sociosActivos,
            'membresias_vigentes' => $membresiasVigentes,
            'accesos_hoy' => [
                'permitidos' => (int) ($accesosHoy->permitidos ?? 0),
                'rechazados' => (int) ($accesosHoy->rechazados ?? 0),
            ],
            'turnos_abiertos' => $turnosAbiertos,
            'ventas_hoy' => [
                'cantidad' => (int) ($ventasHoy->cantidad ?? 0),
                'total_centimos' => (int) ($ventasHoy->total_centimos ?? 0),
            ],
            'productos_bajo_minimo' => $existenciasBajoMinimo,
        ]);
    }

    public function reporteVentas(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarPermiso($request, 'ingresos.ver');

        $data = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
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

        $baseVentas = DB::table('ventas')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->whereDate('vendido_en', '>=', $desde)
            ->whereDate('vendido_en', '<=', $hasta)
            ->when($sedeId !== null, fn ($q) => $q->where('sede_id', $sedeId))
            ->when($sedesRestringidas !== null, fn ($q) => $q->whereIn('sede_id', $sedesRestringidas));

        $totales = (clone $baseVentas)
            ->selectRaw('count(*) as total_transacciones, coalesce(sum(total_centimos), 0) as ingresos_totales_centimos')
            ->first();

        $porCategoria = DB::table('detalles_venta as d')
            ->join('ventas as v', 'v.id', '=', 'd.venta_id')
            ->join('productos as p', 'p.id', '=', 'd.producto_id')
            ->leftJoin('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->where('v.organizacion_id', $organizacionId)
            ->whereNull('v.anulado_en')
            ->whereDate('v.vendido_en', '>=', $desde)
            ->whereDate('v.vendido_en', '<=', $hasta)
            ->when($sedeId !== null, fn ($q) => $q->where('v.sede_id', $sedeId))
            ->when($sedesRestringidas !== null, fn ($q) => $q->whereIn('v.sede_id', $sedesRestringidas))
            ->groupByRaw("coalesce(c.nombre, 'Sin categoría')")
            ->selectRaw("coalesce(c.nombre, 'Sin categoría') as categoria, sum(d.cantidad) as unidades, sum(d.cantidad * d.precio_unitario_centimos) as total_centimos")
            ->orderByDesc('total_centimos')
            ->get();

        $tendenciaDiaria = (clone $baseVentas)
            ->groupByRaw('date(vendido_en)')
            ->selectRaw('date(vendido_en) as fecha, count(*) as transacciones, sum(total_centimos) as total_centimos')
            ->orderBy('fecha')
            ->get();

        // Desgloses detallados (top productos, por punto de venta, por empleado) solo a partir de Plus (`reportes_detallados`).
        $incluyeDetallados = $this->planTieneFuncion($request, 'reportes_detallados');

        $topProductos = $incluyeDetallados
            ? DB::table('detalles_venta as d')
                ->join('ventas as v', 'v.id', '=', 'd.venta_id')
                ->join('productos as p', 'p.id', '=', 'd.producto_id')
                ->where('v.organizacion_id', $organizacionId)
                ->whereNull('v.anulado_en')
                ->whereDate('v.vendido_en', '>=', $desde)
                ->whereDate('v.vendido_en', '<=', $hasta)
                ->when($sedeId !== null, fn ($q) => $q->where('v.sede_id', $sedeId))
                ->when($sedesRestringidas !== null, fn ($q) => $q->whereIn('v.sede_id', $sedesRestringidas))
                ->groupBy('p.id', 'p.sku', 'p.nombre')
                ->selectRaw('p.id, p.sku, p.nombre, sum(d.cantidad) as unidades_vendidas, sum(d.cantidad * d.precio_unitario_centimos) as total_centimos')
                ->orderByDesc('unidades_vendidas')
                ->limit(10)
                ->get()
            : [];

        $porPuntoVenta = $incluyeDetallados
            ? DB::table('ventas as v')
                ->join('puntos_venta as pv', 'pv.id', '=', 'v.punto_venta_id')
                ->where('v.organizacion_id', $organizacionId)
                ->whereNull('v.anulado_en')
                ->whereDate('v.vendido_en', '>=', $desde)
                ->whereDate('v.vendido_en', '<=', $hasta)
                ->when($sedeId !== null, fn ($q) => $q->where('v.sede_id', $sedeId))
                ->when($sedesRestringidas !== null, fn ($q) => $q->whereIn('v.sede_id', $sedesRestringidas))
                ->groupBy('pv.id', 'pv.nombre')
                ->selectRaw('pv.id, pv.nombre, count(*) as transacciones, sum(v.total_centimos) as total_centimos')
                ->orderByDesc('total_centimos')
                ->get()
            : [];

        $porEmpleado = $incluyeDetallados
            ? DB::table('ventas as v')
                ->join('personal as per', 'per.id', '=', 'v.personal_id')
                ->join('usuarios as u', 'u.id', '=', 'per.usuario_id')
                ->where('v.organizacion_id', $organizacionId)
                ->whereNull('v.anulado_en')
                ->whereDate('v.vendido_en', '>=', $desde)
                ->whereDate('v.vendido_en', '<=', $hasta)
                ->when($sedeId !== null, fn ($q) => $q->where('v.sede_id', $sedeId))
                ->when($sedesRestringidas !== null, fn ($q) => $q->whereIn('v.sede_id', $sedesRestringidas))
                ->groupBy('per.id', 'u.nombre')
                ->selectRaw('per.id as personal_id, u.nombre, count(*) as transacciones, sum(v.total_centimos) as total_centimos')
                ->orderByDesc('total_centimos')
                ->get()
            : [];

        return response()->json([
            'rango' => ['desde' => $desde, 'hasta' => $hasta],
            'ingresos_totales_centimos' => (int) ($totales->ingresos_totales_centimos ?? 0),
            'total_transacciones' => (int) ($totales->total_transacciones ?? 0),
            'por_categoria' => $porCategoria,
            'top_productos' => $topProductos,
            'por_punto_venta' => $porPuntoVenta,
            'por_empleado' => $porEmpleado,
            'tendencia_diaria' => $tendenciaDiaria,
        ]);
    }
}
