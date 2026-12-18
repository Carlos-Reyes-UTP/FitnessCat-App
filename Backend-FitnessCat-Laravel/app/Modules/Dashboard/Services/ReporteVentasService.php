<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Ventas\Models\Venta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReporteVentasService
{
    private const METODOS_BASE = ['Efectivo', 'Tarjeta', 'Yape', 'Plin', 'Yape / Plin', 'Transferencia'];

    /**
     * Genera los agregados del reporte de ventas compartidos por API y Web.
     *
     * @param  list<int>|null  $sedesRestringidas
     * @return array<string, mixed>
     */
    public function generarReporte(
        int $organizacionId,
        ?int $sedeId,
        ?array $sedesRestringidas,
        string $desde,
        string $hasta,
        bool $incluyeDetallados,
        ?string $metodo = null,
    ): array {
        $inicioUtc = Carbon::parse($desde, 'America/Lima')->startOfDay()->utc();
        $finUtc = Carbon::parse($hasta, 'America/Lima')->startOfDay()->addDay()->utc();
        $metodoNormalizado = $this->normalizarMetodo($metodo);

        $baseVentas = DB::table('ventas')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->where('vendido_en', '>=', $inicioUtc)
            ->where('vendido_en', '<', $finUtc)
            ->when($sedeId !== null, static fn (QueryBuilder $q) => $q->where('sede_id', $sedeId))
            ->when($sedesRestringidas !== null, static fn (QueryBuilder $q) => $q->whereIn('sede_id', $sedesRestringidas))
            ->when($metodoNormalizado !== null, function (QueryBuilder $q) use ($organizacionId, $metodoNormalizado): void {
                $this->aplicarFiltroMetodoQuery($q, 'ventas.id', $organizacionId, $metodoNormalizado);
            });

        $netos = DB::table('pagos as p')
            ->whereIn('p.venta_id', (clone $baseVentas)->select('id'))
            ->where('p.organizacion_id', $organizacionId)
            ->when($metodoNormalizado !== null, static fn (QueryBuilder $q) => $q->whereRaw('lower(trim(p.metodo)) = ?', [$metodoNormalizado]))
            ->selectRaw('lower(trim(p.metodo)) as medio, sum(p.importe_centimos - (select coalesce(sum(d.importe_centimos), 0) from devoluciones d where d.pago_id = p.id)) as neto')
            ->groupBy('medio')->orderBy('medio')->pluck('neto', 'medio')->map(static fn ($valor): int => (int) $valor);

        $totales = (clone $baseVentas)
            ->selectRaw('count(*) as total_transacciones, coalesce(sum(total_centimos), 0) as ingresos_totales_centimos')
            ->first();

        $porCategoria = DB::table('detalles_venta as d')
            ->join('ventas as v', 'v.id', '=', 'd.venta_id')
            ->join('productos as p', 'p.id', '=', 'd.producto_id')
            ->leftJoin('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->where('v.organizacion_id', $organizacionId)
            ->whereNull('v.anulado_en')
            ->where('v.vendido_en', '>=', $inicioUtc)
            ->where('v.vendido_en', '<', $finUtc)
            ->when($sedeId !== null, static fn (QueryBuilder $q) => $q->where('v.sede_id', $sedeId))
            ->when($sedesRestringidas !== null, static fn (QueryBuilder $q) => $q->whereIn('v.sede_id', $sedesRestringidas))
            ->when($metodoNormalizado !== null, function (QueryBuilder $q) use ($organizacionId, $metodoNormalizado): void {
                $this->aplicarFiltroMetodoQuery($q, 'v.id', $organizacionId, $metodoNormalizado);
            })
            ->groupByRaw("coalesce(c.nombre, 'Sin categoría')")
            ->selectRaw("coalesce(c.nombre, 'Sin categoría') as categoria, sum(d.cantidad) as unidades, sum(d.cantidad * d.precio_unitario_centimos) as total_centimos")
            ->orderByDesc('total_centimos')
            ->get();

        $tendenciaDiaria = (clone $baseVentas)
            ->groupByRaw("date(vendido_en AT TIME ZONE 'UTC' AT TIME ZONE 'America/Lima')")
            ->selectRaw("date(vendido_en AT TIME ZONE 'UTC' AT TIME ZONE 'America/Lima') as fecha, count(*) as transacciones, sum(total_centimos) as total_centimos")
            ->orderBy('fecha')
            ->get();

        $topProductos = $incluyeDetallados
            ? DB::table('detalles_venta as d')
                ->join('ventas as v', 'v.id', '=', 'd.venta_id')
                ->join('productos as p', 'p.id', '=', 'd.producto_id')
                ->where('v.organizacion_id', $organizacionId)
                ->whereNull('v.anulado_en')
                ->where('v.vendido_en', '>=', $inicioUtc)
                ->where('v.vendido_en', '<', $finUtc)
                ->when($sedeId !== null, static fn (QueryBuilder $q) => $q->where('v.sede_id', $sedeId))
                ->when($sedesRestringidas !== null, static fn (QueryBuilder $q) => $q->whereIn('v.sede_id', $sedesRestringidas))
                ->when($metodoNormalizado !== null, function (QueryBuilder $q) use ($organizacionId, $metodoNormalizado): void {
                    $this->aplicarFiltroMetodoQuery($q, 'v.id', $organizacionId, $metodoNormalizado);
                })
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
                ->where('v.vendido_en', '>=', $inicioUtc)
                ->where('v.vendido_en', '<', $finUtc)
                ->when($sedeId !== null, static fn (QueryBuilder $q) => $q->where('v.sede_id', $sedeId))
                ->when($sedesRestringidas !== null, static fn (QueryBuilder $q) => $q->whereIn('v.sede_id', $sedesRestringidas))
                ->when($metodoNormalizado !== null, function (QueryBuilder $q) use ($organizacionId, $metodoNormalizado): void {
                    $this->aplicarFiltroMetodoQuery($q, 'v.id', $organizacionId, $metodoNormalizado);
                })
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
                ->where('v.vendido_en', '>=', $inicioUtc)
                ->where('v.vendido_en', '<', $finUtc)
                ->when($sedeId !== null, static fn (QueryBuilder $q) => $q->where('v.sede_id', $sedeId))
                ->when($sedesRestringidas !== null, static fn (QueryBuilder $q) => $q->whereIn('v.sede_id', $sedesRestringidas))
                ->when($metodoNormalizado !== null, function (QueryBuilder $q) use ($organizacionId, $metodoNormalizado): void {
                    $this->aplicarFiltroMetodoQuery($q, 'v.id', $organizacionId, $metodoNormalizado);
                })
                ->groupBy('per.id', 'u.nombre')
                ->selectRaw('per.id as personal_id, u.nombre, count(*) as transacciones, sum(v.total_centimos) as total_centimos')
                ->orderByDesc('total_centimos')
                ->get()
            : [];

        return [
            'rango' => ['desde' => $desde, 'hasta' => $hasta],
            'neto_por_medio_centimos' => $netos->all(),
            'ingresos_totales_centimos' => (int) ($totales->ingresos_totales_centimos ?? 0),
            'total_transacciones' => (int) ($totales->total_transacciones ?? 0),
            'por_categoria' => $porCategoria,
            'top_productos' => $topProductos,
            'por_punto_venta' => $porPuntoVenta,
            'por_empleado' => $porEmpleado,
            'tendencia_diaria' => $tendenciaDiaria,
        ];
    }

    /**
     * @param  list<int>|null  $sedesRestringidas
     */
    public function listarVentasDetalladas(
        int $organizacionId,
        ?int $sedeId,
        ?array $sedesRestringidas,
        string $desde,
        string $hasta,
        ?string $metodo = null,
        int $porPagina = 20,
    ): LengthAwarePaginator {
        return $this->queryVentasDetalle($organizacionId, $sedeId, $sedesRestringidas, $desde, $hasta, $metodo)
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * @param  list<int>|null  $sedesRestringidas
     * @return Collection<int, Venta>
     */
    public function ventasParaExportar(
        int $organizacionId,
        ?int $sedeId,
        ?array $sedesRestringidas,
        string $desde,
        string $hasta,
        ?string $metodo = null,
    ): Collection {
        return $this->queryVentasDetalle($organizacionId, $sedeId, $sedesRestringidas, $desde, $hasta, $metodo)
            ->limit(5000)
            ->get();
    }

    /**
     * @return list<string>
     */
    public function metodosPagoDisponibles(int $organizacionId): array
    {
        $usados = DB::table('pagos')
            ->where('organizacion_id', $organizacionId)
            ->distinct()
            ->pluck('metodo')
            ->filter(static fn ($m): bool => is_string($m) && trim($m) !== '')
            ->all();

        $resultado = [];
        $vistos = [];

        foreach (array_merge(self::METODOS_BASE, $usados) as $metodo) {
            $clave = mb_strtolower(trim($metodo));
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $resultado[] = trim($metodo);
        }

        return $resultado;
    }

    /**
     * @param  list<int>|null  $sedesRestringidas
     * @return EloquentBuilder<Venta>
     */
    private function queryVentasDetalle(
        int $organizacionId,
        ?int $sedeId,
        ?array $sedesRestringidas,
        string $desde,
        string $hasta,
        ?string $metodo,
    ): EloquentBuilder {
        $inicioUtc = Carbon::parse($desde, 'America/Lima')->startOfDay()->utc();
        $finUtc = Carbon::parse($hasta, 'America/Lima')->startOfDay()->addDay()->utc();
        $metodoNormalizado = $this->normalizarMetodo($metodo);

        return Venta::with(['sede', 'puntoVenta', 'personal.usuario', 'socio', 'detalles', 'pagos'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->where('vendido_en', '>=', $inicioUtc)
            ->where('vendido_en', '<', $finUtc)
            ->when($sedeId !== null, static fn (EloquentBuilder $q) => $q->where('sede_id', $sedeId))
            ->when($sedesRestringidas !== null, static fn (EloquentBuilder $q) => $q->whereIn('sede_id', $sedesRestringidas))
            ->when($metodoNormalizado !== null, static function (EloquentBuilder $q) use ($organizacionId, $metodoNormalizado): void {
                $q->whereHas('pagos', static function (EloquentBuilder $pg) use ($organizacionId, $metodoNormalizado): void {
                    $pg->where('organizacion_id', $organizacionId)
                        ->whereRaw('lower(trim(metodo)) = ?', [$metodoNormalizado]);
                });
            })
            ->orderByDesc('vendido_en')
            ->orderByDesc('id');
    }

    private function aplicarFiltroMetodoQuery(QueryBuilder $query, string $columnaVentaId, int $organizacionId, string $metodoNormalizado): void
    {
        $query->whereExists(static function (QueryBuilder $sub) use ($columnaVentaId, $organizacionId, $metodoNormalizado): void {
            $sub->selectRaw('1')
                ->from('pagos as pg')
                ->whereColumn('pg.venta_id', $columnaVentaId)
                ->where('pg.organizacion_id', $organizacionId)
                ->whereRaw('lower(trim(pg.metodo)) = ?', [$metodoNormalizado]);
        });
    }

    private function normalizarMetodo(?string $metodo): ?string
    {
        if ($metodo === null) {
            return null;
        }

        $limpio = trim($metodo);

        return $limpio === '' ? null : mb_strtolower($limpio);
    }
}
