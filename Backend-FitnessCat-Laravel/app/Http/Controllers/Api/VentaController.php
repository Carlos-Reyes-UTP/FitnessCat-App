<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetalleVenta;
use App\Models\Existencia;
use App\Models\Lote;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Personal;
use App\Models\Producto;
use App\Models\TurnoCaja;
use App\Models\Venta;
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

        $query = Venta::with(['sede', 'socio', 'detalles.producto', 'pagos'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('turno_caja_id')) {
            $query->where('turno_caja_id', $request->integer('turno_caja_id'));
        }

        return response()->json($query->orderByDesc('vendido_en')->paginate($this->limitePorPagina($request)));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $venta = Venta::with(['sede', 'socio', 'personal.usuario', 'detalles.producto', 'detalles.lote', 'pagos.devolucion'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarSede($request, (int) $venta->sede_id);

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
            'socio_id' => ['nullable', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'items.*.lote_id' => ['required', 'integer', Rule::exists('lotes', 'id')->where('organizacion_id', $organizacionId)],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio_unitario_centimos' => ['nullable', 'integer', 'min:0'],
            'pago' => ['nullable', 'array'],
            'pago.metodo' => ['required_with:pago', 'string', 'max:50'],
            'pago.importe_centimos' => ['required_with:pago', 'integer', 'min:1'],
            'pago.clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $this->autorizarSede($request, (int) $data['sede_id']);

        // Solo el propietario del gimnasio puede sobrescribir el precio unitario de catálogo.
        $intentaSobrescribirPrecio = collect($data['items'])->contains(
            static fn (array $item): bool => isset($item['precio_unitario_centimos'])
        );

        if ($intentaSobrescribirPrecio && $personalActual->rol !== 'propietario') {
            return response()->json([
                'message' => 'Solo el propietario puede sobrescribir precios en las ventas.',
            ], 403);
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Venta::with(['detalles.producto', 'pagos'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarSede($request, (int) $existente->sede_id);

            return response()->json($existente);
        }

        $turno = TurnoCaja::where('organizacion_id', $organizacionId)
            ->where('sede_id', $data['sede_id'])
            ->findOrFail($data['turno_caja_id']);

        if ($turno->cerrado_en !== null) {
            return response()->json(['message' => 'El turno de caja está cerrado.'], 422);
        }

        $venta = DB::transaction(function () use ($data, $organizacionId, $personalActual, $claveSolicitud) {
            $ahora = now();
            $totalCentimos = 0;
            $itemsPreparados = [];

            foreach ($data['items'] as $item) {
                $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($item['producto_id']);

                if ($producto->retirado_en !== null) {
                    abort(422, 'El producto seleccionado está retirado.');
                }

                // Integridad cruzada: el lote indicado debe pertenecer al producto y organización.
                $loteValido = Lote::where('organizacion_id', $organizacionId)
                    ->where('producto_id', $producto->id)
                    ->whereKey($item['lote_id'])
                    ->exists();

                if (! $loteValido) {
                    abort(422, 'El lote seleccionado no corresponde al producto indicado.');
                }

                $precioUnitario = $item['precio_unitario_centimos'] ?? $producto->precio_centimos;
                $subtotal = $precioUnitario * $item['cantidad'];
                $totalCentimos += $subtotal;

                $itemsPreparados[] = [
                    'producto_id' => $producto->id,
                    'lote_id' => $item['lote_id'],
                    'cantidad' => $item['cantidad'],
                    'precio_unitario_centimos' => $precioUnitario,
                ];
            }

            $venta = Venta::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $data['sede_id'],
                'personal_id' => $personalActual->id,
                'socio_id' => $data['socio_id'] ?? null,
                'turno_caja_id' => $data['turno_caja_id'],
                'vendido_en' => $ahora,
                'total_centimos' => $totalCentimos,
                'clave_solicitud' => $claveSolicitud,
            ]);

            foreach ($itemsPreparados as $idx => $item) {
                $existencia = Existencia::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $data['sede_id'])
                    ->where('producto_id', $item['producto_id'])
                    ->where('lote_id', $item['lote_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $existencia || $existencia->cantidad < $item['cantidad']) {
                    abort(422, 'Stock insuficiente para el producto ID '.$item['producto_id'].'.');
                }

                $existencia->decrement('cantidad', $item['cantidad']);

                $detalle = DetalleVenta::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $data['sede_id'],
                    'venta_id' => $venta->id,
                    'producto_id' => $item['producto_id'],
                    'lote_id' => $item['lote_id'],
                    'cantidad' => $item['cantidad'],
                    'precio_unitario_centimos' => $item['precio_unitario_centimos'],
                ]);

                MovimientoInventario::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $data['sede_id'],
                    'personal_id' => $personalActual->id,
                    'producto_id' => $item['producto_id'],
                    'lote_id' => $item['lote_id'],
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

                Pago::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $data['sede_id'],
                    'personal_id' => $personalActual->id,
                    'turno_caja_id' => $data['turno_caja_id'],
                    'venta_id' => $venta->id,
                    'membresia_id' => null,
                    'importe_centimos' => $totalCentimos,
                    'metodo' => $data['pago']['metodo'],
                    'pagado_en' => $ahora,
                    'clave_solicitud' => trim((string) ($data['pago']['clave_solicitud'] ?? $claveSolicitud.'-PAGO')),
                ]);
            }

            return $venta->load(['detalles.producto', 'pagos']);
        });

        return response()->json($venta, 201);
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $venta = Venta::with('detalles')
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarSede($request, (int) $venta->sede_id);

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
                    ->where('producto_id', $detalle->producto_id)
                    ->where('lote_id', $detalle->lote_id)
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
                    'lote_id' => $detalle->lote_id,
                    'detalle_venta_id' => $detalle->id,
                    'variacion' => $detalle->cantidad,
                    'tipo' => 'reversion',
                    'ocurrido_en' => $ahora,
                    'clave_solicitud' => $venta->clave_solicitud.'-REV-'.$detalle->id,
                ]);
            }

            return $venta->fresh(['detalles.producto', 'pagos']);
        });

        return response()->json($venta);
    }
}
