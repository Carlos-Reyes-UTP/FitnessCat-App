<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Existencia;
use App\Models\Membresia;
use App\Models\Personal;
use App\Models\RegistroAcceso;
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
        $hoy = now()->toDateString();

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

        $existenciasBajoMinimo = Existencia::with(['producto', 'lote', 'sede'])
            ->where('organizacion_id', $organizacionId)
            ->whereColumn('cantidad', '<=', 'minimo')
            ->tap($filtrarSede)
            ->orderBy('cantidad')
            ->limit(10)
            ->get();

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

        $data = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $desde = $data['desde'] ?? now()->startOfMonth()->toDateString();
        $hasta = $data['hasta'] ?? now()->toDateString();
        $sedeId = isset($data['sede_id']) ? (int) $data['sede_id'] : null;

        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        $sedesRestringidas = $sedeId === null && ! $personalActual->tieneAccesoATodasLasSedes()
            ? $personalActual->sedeIdsPermitidas()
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
            ->where('v.organizacion_id', $organizacionId)
            ->whereNull('v.anulado_en')
            ->whereDate('v.vendido_en', '>=', $desde)
            ->whereDate('v.vendido_en', '<=', $hasta)
            ->when($sedeId !== null, fn ($q) => $q->where('v.sede_id', $sedeId))
            ->when($sedesRestringidas !== null, fn ($q) => $q->whereIn('v.sede_id', $sedesRestringidas))
            ->groupByRaw("coalesce(p.categoria, 'Sin categoría')")
            ->selectRaw("coalesce(p.categoria, 'Sin categoría') as categoria, sum(d.cantidad) as unidades, sum(d.cantidad * d.precio_unitario_centimos) as total_centimos")
            ->orderByDesc('total_centimos')
            ->get();

        $topProductos = DB::table('detalles_venta as d')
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
            ->get();

        $tendenciaDiaria = (clone $baseVentas)
            ->groupByRaw('date(vendido_en)')
            ->selectRaw('date(vendido_en) as fecha, count(*) as transacciones, sum(total_centimos) as total_centimos')
            ->orderBy('fecha')
            ->get();

        return response()->json([
            'rango' => ['desde' => $desde, 'hasta' => $hasta],
            'ingresos_totales_centimos' => (int) ($totales->ingresos_totales_centimos ?? 0),
            'total_transacciones' => (int) ($totales->total_transacciones ?? 0),
            'por_categoria' => $porCategoria,
            'top_productos' => $topProductos,
            'tendencia_diaria' => $tendenciaDiaria,
        ]);
    }
}
