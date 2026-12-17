<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Ventas\Models\DetalleVenta;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Personal\Models\Personal;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VentaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver']);

        $query = Venta::with(['sede', 'puntoVenta', 'socio', 'detalles.producto', 'pagos'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('punto_venta_id')) {
            $pv = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($request->integer('punto_venta_id'));
            $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver'], (int) $pv->sede_id, (int) $pv->area_id);
            $query->where('punto_venta_id', $pv->id);
        }

        if ($request->filled('turno_caja_id')) {
            $query->where('turno_caja_id', $request->integer('turno_caja_id'));
        }

        return response()->json($query->orderByDesc('vendido_en')->paginate($this->limitePorPagina($request)));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $venta = Venta::with(['sede', 'puntoVenta.area', 'socio', 'personal.usuario', 'detalles.producto', 'detalles.almacen', 'pagos.devolucion'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver'], (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        return response()->json($venta);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'punto_venta_id' => ['nullable', 'integer', Rule::exists('puntos_venta', 'id')->where('organizacion_id', $organizacionId)],
            'socio_id' => ['nullable', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio_unitario_centimos' => ['nullable', 'integer', 'min:0'],
            'pago' => ['nullable', 'array'],
            'pago.metodo' => ['required_with:pago', 'string', 'max:50'],
            'pago.importe_centimos' => ['required_with:pago', 'integer', 'min:1'],
            'pago.clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $sedeId = (int) $data['sede_id'];
        $this->autorizarSede($request, $sedeId);

        $turno = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->where('sede_id', $sedeId)
            ->findOrFail($data['turno_caja_id']);

        if (isset($data['punto_venta_id']) && (int) $data['punto_venta_id'] !== (int) $turno->punto_venta_id) {
            return response()->json(['message' => 'El punto de venta no coincide con el turno de caja indicado.'], 422);
        }

        $puntoVenta = $turno->puntoVenta;

        if (! $puntoVenta || ! $puntoVenta->activo || ! $puntoVenta->vende_productos || $puntoVenta->almacen_id === null) {
            return response()->json(['message' => 'El punto de venta del turno está inactivo o no vende productos.'], 422);
        }

        $areaId = (int) $puntoVenta->area_id;
        $this->autorizarPermiso($request, 'ventas.crear', $sedeId, $areaId);

        if (! empty($data['pago'])) {
            $this->autorizarPermiso($request, 'ventas.cobrar', $sedeId, $areaId);
        }

        // Sobrescribir el precio de catálogo requiere el permiso `precios.cambiar` en el alcance de la venta.
        $intentaSobrescribirPrecio = collect($data['items'])->contains(
            static fn (array $item): bool => isset($item['precio_unitario_centimos'])
        );

        if ($intentaSobrescribirPrecio) {
            $this->autorizarPermiso($request, 'precios.cambiar', $sedeId, $areaId);
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Venta::with(['puntoVenta', 'detalles.producto', 'pagos'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarPermiso($request, 'ventas.crear', (int) $existente->sede_id, (int) $existente->puntoVenta->area_id);

            return response()->json($existente);
        }

        if ($turno->cerrado_en !== null) {
            return response()->json(['message' => 'El turno de caja está cerrado.'], 422);
        }

        $venta = DB::transaction(function () use ($data, $organizacionId, $sedeId, $puntoVenta, $personalActual, $claveSolicitud) {
            $ahora = now();
            $totalCentimos = 0;
            $itemsPreparados = [];
            $almacenId = (int) $puntoVenta->almacen_id;

            foreach ($data['items'] as $item) {
                $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($item['producto_id']);

                if ($producto->retirado_en !== null) {
                    abort(422, 'El producto seleccionado está retirado.');
                }

                // En v4, cada producto vendido debe estar habilitado explícitamente en punto_venta_productos.
                $habilitadoEnPos = PuntoVentaProducto::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->where('punto_venta_id', $puntoVenta->id)
                    ->where('producto_id', $producto->id)
                    ->exists();

                if (! $habilitadoEnPos) {
                    abort(422, 'El producto ID '.$producto->id.' no está habilitado en este punto de venta.');
                }

                $precioUnitario = $item['precio_unitario_centimos'] ?? $producto->precio_centimos;
                $subtotal = $precioUnitario * $item['cantidad'];
                $totalCentimos += $subtotal;

                $itemsPreparados[] = [
                    'producto_id' => $producto->id,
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

            foreach ($itemsPreparados as $idx => $item) {
                $existencia = Existencia::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->where('almacen_id', $item['almacen_id'])
                    ->where('producto_id', $item['producto_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $existencia || $existencia->cantidad < $item['cantidad']) {
                    abort(422, 'Stock insuficiente para el producto ID '.$item['producto_id'].'.');
                }

                $existencia->decrement('cantidad', $item['cantidad']);

                $detalle = DetalleVenta::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'venta_id' => $venta->id,
                    'punto_venta_id' => $puntoVenta->id,
                    'almacen_id' => $item['almacen_id'],
                    'producto_id' => $item['producto_id'],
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
                    'clave_solicitud' => $claveSolicitud.'-DET-'.$idx,
                ]);
            }

            if (! empty($data['pago'])) {
                // El gimnasio solo acepta pago único y exacto por el total calculado en el servidor (sin cuotas).
                if ((int) $data['pago']['importe_centimos'] !== $totalCentimos) {
                    abort(422, 'El importe del pago debe coincidir exactamente con el total de la venta.');
                }

                $clavePago = trim((string) ($data['pago']['clave_solicitud'] ?? $claveSolicitud.'-PAGO'));

                if (Pago::where('organizacion_id', $organizacionId)->where('clave_solicitud', $clavePago)->exists()) {
                    abort(422, 'La clave_solicitud del pago ya fue utilizada.');
                }

                Pago::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'personal_id' => $personalActual->id,
                    'turno_caja_id' => $data['turno_caja_id'],
                    'venta_id' => $venta->id,
                    'membresia_id' => null,
                    'importe_centimos' => $totalCentimos,
                    'metodo' => $data['pago']['metodo'],
                    'pagado_en' => $ahora,
                    'clave_solicitud' => $clavePago,
                ]);
            }

            return $venta->load(['puntoVenta', 'detalles.producto', 'detalles.almacen', 'pagos']);
        });

        return response()->json($venta, 201);
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $venta = Venta::with(['detalles', 'puntoVenta'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarPermiso($request, 'ventas.anular', (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        if ($venta->anulado_en !== null) {
            return response()->json(['message' => 'La venta ya fue anulada.'], 422);
        }

        $venta = DB::transaction(function () use ($venta, $organizacionId, $personalActual) {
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

                if ($existencia) {
                    $existencia->increment('cantidad', $detalle->cantidad);
                }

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

            return $venta->fresh(['puntoVenta', 'detalles.producto', 'pagos']);
        });

        return response()->json($venta);
    }
}
