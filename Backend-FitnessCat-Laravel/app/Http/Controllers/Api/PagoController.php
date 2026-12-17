<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PagoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver']);

        $query = Pago::with(['venta.puntoVenta', 'membresia.socio', 'turnoCaja.puntoVenta', 'devolucion'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('turno_caja_id')) {
            $query->where('turno_caja_id', $request->integer('turno_caja_id'));
        }

        return response()->json($query->orderByDesc('pagado_en')->paginate($this->limitePorPagina($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'venta_id' => ['nullable', 'integer', Rule::exists('ventas', 'id')->where('organizacion_id', $organizacionId)],
            'membresia_id' => ['nullable', 'integer', Rule::exists('membresias', 'id')->where('organizacion_id', $organizacionId)],
            'importe_centimos' => ['required', 'integer', 'min:1'],
            'metodo' => ['required', 'string', 'max:50'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $sedeId = (int) $data['sede_id'];
        $this->autorizarSede($request, $sedeId);

        if (empty($data['venta_id']) === empty($data['membresia_id'])) {
            return response()->json([
                'message' => 'El pago debe asociarse exactamente a una venta_id o a una membresia_id.',
            ], 422);
        }

        $turno = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->where('sede_id', $sedeId)
            ->findOrFail($data['turno_caja_id']);

        $puntoVenta = $turno->puntoVenta;
        if (! $puntoVenta || ! $puntoVenta->activo) {
            return response()->json(['message' => 'El punto de venta del turno está inactivo.'], 422);
        }

        $areaId = (int) $puntoVenta->area_id;

        if (! empty($data['venta_id'])) {
            $this->autorizarPermiso($request, 'ventas.cobrar', $sedeId, $areaId);
            if (! $puntoVenta->vende_productos) {
                return response()->json(['message' => 'Este punto de venta no está habilitado para cobrar ventas de productos.'], 422);
            }
        } else {
            $this->autorizarPermiso($request, 'membresias.cobrar', $sedeId, $areaId);
            if (! $puntoVenta->vende_membresias) {
                return response()->json(['message' => 'Este punto de venta no está habilitado para cobrar membresías.'], 422);
            }
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Pago::where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarSede($request, (int) $existente->sede_id);

            return response()->json($existente);
        }

        if ($turno->cerrado_en !== null) {
            return response()->json(['message' => 'El turno de caja está cerrado.'], 422);
        }

        $pago = DB::transaction(function () use ($data, $organizacionId, $sedeId, $personalActual, $turno, $claveSolicitud): Pago {
            // Integridad cruzada y pago único exacto (sin cuotas ni pagos duplicados/sobre documentos anulados).
            if (! empty($data['venta_id'])) {
                $venta = Venta::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->lockForUpdate()
                    ->find($data['venta_id']);

                if (! $venta) {
                    abort(422, 'La venta seleccionada no pertenece a la sede indicada.');
                }

                if ($venta->anulado_en !== null) {
                    abort(422, 'No se puede registrar un pago para una venta anulada.');
                }

                $yaPagada = Pago::where('organizacion_id', $organizacionId)
                    ->where('venta_id', $venta->id)
                    ->whereDoesntHave('devolucion')
                    ->exists();

                if ($yaPagada) {
                    abort(422, 'Esta venta ya cuenta con un pago registrado.');
                }

                if ((int) $data['importe_centimos'] !== (int) $venta->total_centimos) {
                    abort(422, 'El importe del pago debe coincidir exactamente con el total de la venta.');
                }
            }

            if (! empty($data['membresia_id'])) {
                $membresia = Membresia::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->lockForUpdate()
                    ->find($data['membresia_id']);

                if (! $membresia) {
                    abort(422, 'La membresía seleccionada no pertenece a la sede indicada.');
                }

                if ($membresia->cancelado_en !== null) {
                    abort(422, 'No se puede registrar un pago para una membresía cancelada.');
                }

                $yaPagada = Pago::where('organizacion_id', $organizacionId)
                    ->where('membresia_id', $membresia->id)
                    ->whereDoesntHave('devolucion')
                    ->exists();

                if ($yaPagada) {
                    abort(422, 'Esta membresía ya cuenta con un pago registrado.');
                }

                if ((int) $data['importe_centimos'] !== (int) $membresia->precio_centimos) {
                    abort(422, 'El importe del pago debe coincidir exactamente con el precio de la membresía.');
                }
            }

            return Pago::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $sedeId,
                'personal_id' => $personalActual->id,
                'turno_caja_id' => $turno->id,
                'venta_id' => $data['venta_id'] ?? null,
                'membresia_id' => $data['membresia_id'] ?? null,
                'importe_centimos' => $data['importe_centimos'],
                'metodo' => $data['metodo'],
                'pagado_en' => now(),
                'clave_solicitud' => $claveSolicitud,
            ]);
        });

        return response()->json($pago, 201);
    }

    public function devoluciones(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver']);

        $query = Devolucion::with('pago')
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('turno_caja_id')) {
            $query->where('turno_caja_id', $request->integer('turno_caja_id'));
        }

        return response()->json($query->orderByDesc('devuelto_en')->paginate($this->limitePorPagina($request)));
    }

    public function registrarDevolucion(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'pago_id' => ['required', 'integer', Rule::exists('pagos', 'id')->where('organizacion_id', $organizacionId)],
            'motivo' => ['required', 'string', 'max:255'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $pago = Pago::where('organizacion_id', $organizacionId)->findOrFail($data['pago_id']);

        $turno = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->where('sede_id', $pago->sede_id)
            ->findOrFail($data['turno_caja_id']);

        $areaId = (int) $turno->puntoVenta->area_id;
        $this->autorizarPermiso($request, 'ventas.anular', (int) $pago->sede_id, $areaId);

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Devolucion::where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarPermiso($request, 'ventas.anular', (int) $existente->sede_id, $areaId);

            return response()->json($existente);
        }

        if (Devolucion::where('pago_id', $pago->id)->exists()) {
            return response()->json(['message' => 'Este pago ya tiene una devolución registrada.'], 422);
        }

        if ($turno->cerrado_en !== null) {
            return response()->json(['message' => 'El turno de caja está cerrado.'], 422);
        }

        $devolucion = Devolucion::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $pago->sede_id,
            'personal_id' => $personalActual->id,
            'turno_caja_id' => $turno->id,
            'pago_id' => $pago->id,
            'motivo' => $data['motivo'],
            'devuelto_en' => now(),
            'clave_solicitud' => $claveSolicitud,
        ]);

        return response()->json($devolucion->load('pago'), 201);
    }
}
