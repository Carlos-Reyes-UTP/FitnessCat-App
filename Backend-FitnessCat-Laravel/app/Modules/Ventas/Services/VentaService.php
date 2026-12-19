<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\DetalleVenta;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Support\Idempotencia;
use Illuminate\Support\Facades\DB;

class VentaService
{
    public function __construct(private TurnoCajaService $caja, private PagoService $pagos, private Idempotencia $solicitudes) {}

    public function vender(Personal $personalActual, TurnoCaja $turno, array $data): Venta
    {
        $organizacionId = $personalActual->organizacion_id;
        [$id,$creado] = $this->solicitudes->ejecutarConEstado($organizacionId, $personalActual->id, 'venta', $data, function (string $claveSolicitud) use ($personalActual, $turno, $data, $organizacionId) {
            $actual = $this->caja->bloquearAbierto($turno, $personalActual);
            if (Venta::where('organizacion_id', $organizacionId)->where('clave_solicitud', $claveSolicitud)->exists()) {
                throw new OperacionRechazada('La clave de venta ya está registrada sin datos de reintento verificables.');
            }
            $sedeId = $actual->sede_id;
            $puntoVenta = $actual->puntoVenta;
            if (! $puntoVenta->vende_productos || $puntoVenta->almacen_id === null) {
                throw new OperacionRechazada('El punto de venta no admite ventas de productos.');
            }
            $ahora = now();
            $totalCentimos = 0;
            $itemsPreparados = [];
            $almacenId = (int) $puntoVenta->almacen_id;

            foreach ($data['items'] as $item) {
                $producto = Producto::where('organizacion_id', $organizacionId)->sharedLock()->findOrFail($item['producto_id']);

                if ($producto->retirado_en !== null) {
                    throw new OperacionRechazada('El producto seleccionado está retirado.');
                }

                // En v4, cada producto vendido debe estar habilitado explícitamente en punto_venta_productos.
                $habilitadoEnPos = PuntoVentaProducto::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->where('punto_venta_id', $puntoVenta->id)
                    ->where('producto_id', $producto->id)
                    ->exists();

                if (! $habilitadoEnPos) {
                    throw new OperacionRechazada('El producto ID '.$producto->id.' no está habilitado en este punto de venta.');
                }

                $precioUnitario = $item['precio_unitario_centimos'] ?? $producto->precio_centimos;
                $subtotal = $precioUnitario * $item['cantidad'];
                $totalCentimos += $subtotal;
                if (! is_int($totalCentimos)) {
                    throw new OperacionRechazada('El total supera el importe máximo admitido.');
                }

                $itemsPreparados[] = [
                    'producto_id' => $producto->id,
                    'nombre_ticket' => $producto->nombre,
                    'almacen_id' => $almacenId,
                    'cantidad' => $item['cantidad'],
                    'precio_unitario_centimos' => $precioUnitario,
                ];
            }

            $venta = Venta::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $sedeId,
                'punto_venta_id' => $puntoVenta->id,
                'personal_id' => $personalActual->id,
                'socio_id' => $data['socio_id'] ?? null,
                'turno_caja_id' => $data['turno_caja_id'],
                'vendido_en' => $ahora,
                'total_centimos' => $totalCentimos,
                'clave_solicitud' => $claveSolicitud,
            ]);

            foreach ($itemsPreparados as $item) {
                $existencia = Existencia::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->where('almacen_id', $item['almacen_id'])
                    ->where('producto_id', $item['producto_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $existencia || $existencia->cantidad < $item['cantidad']) {
                    throw new OperacionRechazada('Stock insuficiente para el producto ID '.$item['producto_id'].'.');
                }

                $existencia->decrement('cantidad', $item['cantidad']);

                $detalle = DetalleVenta::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'venta_id' => $venta->id,
                    'punto_venta_id' => $puntoVenta->id,
                    'almacen_id' => $item['almacen_id'],
                    'producto_id' => $item['producto_id'],
                    'nombre_ticket' => $item['nombre_ticket'],
                    'costo_unitario_centimos' => $existencia->costo_promedio_centimos,
                    'cantidad' => $item['cantidad'],
                    'precio_unitario_centimos' => $item['precio_unitario_centimos'],
                ]);

                MovimientoInventario::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'personal_id' => $personalActual->id,
                    'producto_id' => $item['producto_id'],
                    'almacen_id' => $item['almacen_id'],
                    'detalle_venta_id' => $detalle->id,
                    'variacion' => -$item['cantidad'],
                    'tipo' => 'venta',
                    'ocurrido_en' => $ahora,
                    'clave_solicitud' => 'venta-'.$venta->id.'-detalle-'.$detalle->id,
                ]);
            }

            if (isset($data['pagos'])) {
                $this->pagos->registrarPago($personalActual, $actual, $venta, ['pagos' => $data['pagos']], $claveSolicitud.'-PAGO');
            } elseif (! empty($data['pago'])) {
                $this->pagos->registrarPago($personalActual, $actual, $venta, $data['pago'], $data['pago']['clave_solicitud'] ?? $claveSolicitud.'-PAGO');
            }

            return $venta->id;
        });
        $venta = Venta::where('organizacion_id', $organizacionId)->findOrFail($id);
        $venta->wasRecentlyCreated = $creado;

        return $venta;
    }

    public function anular(Personal $personalActual, Venta $original): Venta
    {
        return DB::transaction(function () use ($personalActual, $original) {
            $organizacionId = $personalActual->organizacion_id;
            $turno = $original->turnoCaja;
            $this->caja->bloquearAbierto($turno, $personalActual);
            $venta = Venta::where('organizacion_id', $organizacionId)->lockForUpdate()->findOrFail($original->id);
            if ($venta->anulado_en !== null) {
                throw new OperacionRechazada('La venta ya fue anulada.');
            }
            $ahora = now();

            $venta->update([
                'anulado_en' => $ahora,
                'anulado_por' => $personalActual->id,
            ]);

            foreach ($venta->detalles as $detalle) {
                $existencia = Existencia::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $venta->sede_id)
                    ->where('almacen_id', $detalle->almacen_id)
                    ->where('producto_id', $detalle->producto_id)
                    ->lockForUpdate()
                    ->first();

                if (! $existencia) {
                    throw new OperacionRechazada('No existe el saldo de inventario que se debe restituir.');
                }
                $existencia->incorporar($detalle->cantidad, $detalle->costo_unitario_centimos);

                MovimientoInventario::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $venta->sede_id,
                    'personal_id' => $personalActual->id,
                    'producto_id' => $detalle->producto_id,
                    'almacen_id' => $detalle->almacen_id,
                    'detalle_venta_id' => $detalle->id,
                    'variacion' => $detalle->cantidad,
                    'tipo' => 'reversion',
                    'ocurrido_en' => $ahora,
                    'clave_solicitud' => $venta->clave_solicitud.'-REV-'.$detalle->id,
                ]);
            }

            return $venta;
        }, 3);
    }
}
