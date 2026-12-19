<?php

namespace App\Modules\Inventario\Services;

use App\Modules\Inventario\Models\Existencia;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Services\BitacoraService;
use App\Support\Idempotencia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompraService
{
    public function __construct(private readonly Idempotencia $solicitudes) {}

    /** @return array{object,bool} */
    public function registrar(Personal $actor, array $datos): array
    {
        $sede = (int) $datos['sede_id'];
        abort_unless($actor->cubrePermiso('inventario.ingresar', $sede), 403);
        $org = $actor->organizacion_id;
        $scope = ['organizacion_id' => $org, 'sede_id' => $sede];
        $datos['items'] = collect($datos['items'])->sortBy('producto_id', SORT_NUMERIC)->values()->all();
        [$id,$nuevo] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'compra', $datos, function (string $clave) use ($actor, $datos, $sede, $org, $scope): int {
            $almacen = DB::table('almacenes')->where($scope)->where('id', $datos['almacen_id'])->sharedLock()->first();
            if (! $almacen) {
                throw ValidationException::withMessages(['almacen_id' => 'Selecciona un almacén de la sede.']);
            }
            $proveedor = $datos['proveedor_id'] ?? null;
            if ($proveedor && ! DB::table('proveedores')->where($scope)->where('id', $proveedor)->where('activo', true)->sharedLock()->first()) {
                throw ValidationException::withMessages(['proveedor_id' => 'El proveedor no está disponible en la sede.']);
            }
            $total = collect($datos['items'])->sum(fn ($i) => $i['cantidad'] * $i['costo_unitario_centimos']);
            $base = $scope + ['almacen_id' => $almacen->id];
            $id = DB::table('compras')->insertGetId($base + [
                'proveedor_id' => $proveedor, 'personal_id' => $actor->id, 'referencia' => $datos['referencia'] ?? null,
                'clave_solicitud' => $clave, 'registrado_en' => now(), 'total_centimos' => $total,
            ]);
            foreach ($datos['items'] as $item) {
                $producto = (int) $item['producto_id'];
                if (! DB::table('productos')->where('organizacion_id', $org)->where('id', $producto)->whereNull('retirado_en')->sharedLock()->first()) {
                    throw ValidationException::withMessages(['items' => 'El producto no está disponible en este gimnasio.']);
                }
                $unidad = $base + ['producto_id' => $producto];
                DB::table('existencias')->insertOrIgnore($unidad + ['cantidad' => 0, 'minimo' => 0]);
                $stock = Existencia::where($unidad)->lockForUpdate()->firstOrFail();
                $inicial = $item['costo_inicial_centimos'] ?? null;
                $requiereBase = $stock->cantidad > 0 && $stock->costo_promedio_centimos === null;
                if ($requiereBase && $inicial === null) {
                    throw ValidationException::withMessages(['items' => 'Indica el coste inicial del stock anterior para el producto #'.$producto.'.']);
                }
                if (! $requiereBase && $inicial !== null) {
                    throw ValidationException::withMessages(['items' => 'El producto #'.$producto.' no necesita coste inicial. Deja ese campo vacío.']);
                }
                $stock->incorporar($item['cantidad'], (string) $item['costo_unitario_centimos'], $inicial);
                DB::table('detalles_compra')->insert($unidad + ['compra_id' => $id, 'cantidad' => $item['cantidad'],
                    'costo_unitario_centimos' => $item['costo_unitario_centimos'], 'costo_inicial_centimos' => $inicial]);
                DB::table('movimientos_inventario')->insert($unidad + ['personal_id' => $actor->id, 'tipo' => 'compra', 'variacion' => $item['cantidad'],
                    'nota' => 'Compra #'.$id, 'ocurrido_en' => now(), 'clave_solicitud' => "compra-$id-$producto"]);
            }
            BitacoraService::evento($actor, $sede, 'inventario.compra', 'compras', $id, ['total_centimos' => $total, 'almacen_id' => $almacen->id]);

            return $id;
        });

        return [DB::table('compras')->where($scope)->find($id), $nuevo];
    }

    public function rentabilidad(int $org, int $sede, Carbon $desde, Carbon $hasta): array
    {
        // El reembolso financiero se reparte en proporción al importe de cada línea.
        return DB::select(<<<'SQL'
            WITH ventas_mes AS (
                SELECT v.id, v.total_centimos, coalesce((
                    SELECT sum(d.importe_centimos) FROM pagos p JOIN devoluciones d ON d.pago_id=p.id
                    WHERE p.venta_id=v.id
                ),0) AS devuelto
                FROM ventas v WHERE v.organizacion_id=? AND v.sede_id=? AND v.anulado_en IS NULL
                AND v.vendido_en>=? AND v.vendido_en<?
            ), resumen AS (
                SELECT d.producto_id, p.nombre, sum(d.cantidad)::bigint AS unidades,
                    round(sum(d.cantidad::numeric*d.precio_unitario_centimos*
                        (1-coalesce(v.devuelto/nullif(v.total_centimos::numeric,0),0))))::bigint AS venta_centimos,
                    CASE WHEN bool_and(d.costo_unitario_centimos IS NOT NULL)
                        THEN round(sum(d.cantidad*d.costo_unitario_centimos))::bigint END AS costo_centimos
                FROM ventas_mes v JOIN detalles_venta d ON d.venta_id=v.id JOIN productos p ON p.id=d.producto_id
                GROUP BY d.producto_id,p.nombre
            )
            SELECT *, venta_centimos-costo_centimos AS ganancia_centimos,
              round(100.0*(venta_centimos-costo_centimos)/nullif(venta_centimos,0),2)::float8 AS margen
            FROM resumen ORDER BY nombre, producto_id
        SQL, [$org, $sede, $desde, $hasta]);
    }
}
