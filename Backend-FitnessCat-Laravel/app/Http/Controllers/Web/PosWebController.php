<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\DetalleVenta;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Support\Idempotencia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PosWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'ventas.crear');

        $turnosAbiertos = TurnoCaja::with(['sede', 'puntoVenta'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->whereHas('puntoVenta', static fn ($q) => $q->where('activo', true)->where('vende_productos', true)->whereNotNull('almacen_id'))
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->orderByDesc('abierto_en')
            ->get();

        $turnoActivo = $request->filled('turno_id')
            ? ($turnosAbiertos->firstWhere('id', $request->integer('turno_id')) ?? $turnosAbiertos->first())
            : $turnosAbiertos->first();

        return view('pos.index', [
            'turnoActivo' => $turnoActivo,
            'turnosAbiertos' => $turnosAbiertos,
            'categorias' => Categoria::where('organizacion_id', $organizacionId)->orderBy('nombre')->get(),
            'socioSeleccionado' => Socio::where('organizacion_id', $organizacionId)->whereNull('desactivado_en')->find((int) $request->old('socio_id')),
        ]);
    }

    public function vender(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'socio_id' => ['nullable', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            'metodo' => ['required', 'string', 'max:50'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
        ]);

        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->findOrFail($data['turno_caja_id']);
        $pv = $turno->puntoVenta;

        if (! $pv || ! $pv->activo || ! $pv->vende_productos || $pv->almacen_id === null) {
            return back()->with('error', 'El punto de venta del turno no está habilitado para vender productos.');
        }

        $sedeId = (int) $turno->sede_id;
        $areaId = (int) $pv->area_id;
        $this->autorizarPermiso($request, 'ventas.crear', $sedeId, $areaId);

        $cobraAhora = $personalActual->tienePermiso('ventas.cobrar', $sedeId, $areaId);

        try {
            $ventaId = app(Idempotencia::class)->ejecutar($organizacionId, (int) $personalActual->id, 'venta', $data, function (string $claveSolicitud) use ($data, $organizacionId, $sedeId, $pv, $turno, $personalActual, $cobraAhora, $request): int {
                if (TurnoCaja::where('organizacion_id', $organizacionId)->lockForUpdate()->findOrFail($turno->id)->cerrado_en !== null) {
                    throw new \RuntimeException('El turno de caja ya está cerrado.');
                }
                $ahora = now();
                $totalCentimos = 0;
                $itemsPreparados = [];
                $almacenId = (int) $pv->almacen_id;

                foreach ($data['items'] as $item) {
                    $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($item['producto_id']);
                    if ($producto->retirado_en !== null) {
                        throw new \RuntimeException("El producto {$producto->nombre} está retirado.");
                    }

                    if ($this->planTieneFuncion($request, 'productos_por_punto_venta') && ! PuntoVentaProducto::where('organizacion_id', $organizacionId)->where('punto_venta_id', $pv->id)->where('producto_id', $producto->id)->exists()) {
                        throw new \RuntimeException('El producto no está habilitado en este punto de venta.');
                    }

                    $subtotal = $producto->precio_centimos * (int) $item['cantidad'];
                    $totalCentimos += $subtotal;
                    $itemsPreparados[] = [
                        'producto' => $producto,
                        'cantidad' => (int) $item['cantidad'],
                        'precio' => (int) $producto->precio_centimos,
                    ];
                }

                $venta = Venta::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'punto_venta_id' => $pv->id,
                    'personal_id' => $personalActual->id,
                    'socio_id' => ! empty($data['socio_id']) ? (int) $data['socio_id'] : null,
                    'turno_caja_id' => $turno->id,
                    'vendido_en' => $ahora,
                    'total_centimos' => $totalCentimos,
                    'clave_solicitud' => $claveSolicitud,
                ]);

                foreach ($itemsPreparados as $idx => $item) {
                    $producto = $item['producto'];
                    $existencia = Existencia::where('organizacion_id', $organizacionId)
                        ->where('sede_id', $sedeId)
                        ->where('almacen_id', $almacenId)
                        ->where('producto_id', $producto->id)
                        ->lockForUpdate()
                        ->first();

                    if (! $existencia || $existencia->cantidad < $item['cantidad']) {
                        throw new \RuntimeException("Stock insuficiente para {$producto->nombre}.");
                    }

                    $existencia->decrement('cantidad', $item['cantidad']);

                    $detalle = DetalleVenta::create([
                        'organizacion_id' => $organizacionId,
                        'sede_id' => $sedeId,
                        'venta_id' => $venta->id,
                        'punto_venta_id' => $pv->id,
                        'almacen_id' => $almacenId,
                        'producto_id' => $producto->id,
                        'cantidad' => $item['cantidad'],
                        'precio_unitario_centimos' => $item['precio'],
                    ]);

                    MovimientoInventario::create([
                        'organizacion_id' => $organizacionId,
                        'sede_id' => $sedeId,
                        'personal_id' => $personalActual->id,
                        'producto_id' => $producto->id,
                        'almacen_id' => $almacenId,
                        'detalle_venta_id' => $detalle->id,
                        'variacion' => -$item['cantidad'],
                        'tipo' => 'venta',
                        'ocurrido_en' => $ahora,
                        'clave_solicitud' => $claveSolicitud.'-DET-'.$idx,
                    ]);
                }

                if ($cobraAhora) {
                    Pago::create([
                        'organizacion_id' => $organizacionId,
                        'sede_id' => $sedeId,
                        'personal_id' => $personalActual->id,
                        'turno_caja_id' => $turno->id,
                        'venta_id' => $venta->id,
                        'membresia_id' => null,
                        'importe_centimos' => $totalCentimos,
                        'metodo' => $data['metodo'],
                        'pagado_en' => $ahora,
                        'clave_solicitud' => $claveSolicitud.'-PAGO',
                    ]);
                }

                return (int) $venta->id;
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ventas.show', $ventaId)->with('exito', "Venta #{$ventaId} registrada correctamente.");
    }
}
