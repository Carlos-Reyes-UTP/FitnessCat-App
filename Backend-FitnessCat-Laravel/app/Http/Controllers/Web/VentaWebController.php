<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VentaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver']);

        $query = Venta::with(['sede', 'puntoVenta', 'socio', 'pagos', 'detalles'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        $estado = $request->string('estado', 'todas')->toString();
        if ($estado === 'activas') {
            $query->whereNull('anulado_en');
        } elseif ($estado === 'anuladas') {
            $query->whereNotNull('anulado_en');
        }

        if ($request->filled('fecha')) {
            $query->whereDate('vendido_en', $request->string('fecha')->toString());
        }

        return view('ventas.index', [
            'ventas' => $query->orderByDesc('vendido_en')->paginate(20)->withQueryString(),
            'filtros' => [
                'estado' => $estado,
                'fecha' => $request->string('fecha')->toString(),
            ],
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $venta = Venta::with(['sede', 'puntoVenta.area', 'socio', 'personal.usuario', 'anuladoPor.usuario', 'detalles.producto', 'pagos.devolucion'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver'], (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        return view('ventas.show', ['venta' => $venta]);
    }

    public function anular(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $venta = Venta::with(['detalles', 'puntoVenta'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarPermiso($request, 'ventas.anular', (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        if ($venta->anulado_en !== null) {
            return back()->with('error', 'Esta venta ya fue anulada.');
        }

        DB::transaction(function () use ($venta, $organizacionId, $personalActual): void {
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
        });

        return back()->with('exito', "Venta #{$venta->id} anulada y stock revertido al almacén.");
    }
}
