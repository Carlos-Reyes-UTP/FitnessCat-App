<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Devolucion;
use App\Models\Membresia;
use App\Models\Pago;
use App\Models\Personal;
use App\Models\TurnoCaja;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PagoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Pago::with(['venta', 'membresia.socio', 'devolucion'])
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

        $this->autorizarSede($request, (int) $data['sede_id']);

        if (empty($data['venta_id']) === empty($data['membresia_id'])) {
            return response()->json([
                'message' => 'El pago debe asociarse exactamente a una venta_id o a una membresia_id.',
            ], 422);
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Pago::where('organizacion_id', $organizacionId)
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

        // Integridad cruzada: la venta o membresía pagada debe pertenecer a la misma sede del pago y del turno.
        if (! empty($data['venta_id'])) {
            $ventaEnSede = Venta::where('organizacion_id', $organizacionId)
                ->where('sede_id', $data['sede_id'])
                ->whereKey($data['venta_id'])
                ->exists();

            if (! $ventaEnSede) {
                return response()->json(['message' => 'La venta seleccionada no pertenece a la sede indicada.'], 422);
            }
        }

        if (! empty($data['membresia_id'])) {
            $membresiaEnSede = Membresia::where('organizacion_id', $organizacionId)
                ->where('sede_id', $data['sede_id'])
                ->whereKey($data['membresia_id'])
                ->exists();

            if (! $membresiaEnSede) {
                return response()->json(['message' => 'La membresía seleccionada no pertenece a la sede indicada.'], 422);
            }
        }

        $pago = Pago::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'personal_id' => $personalActual->id,
            'turno_caja_id' => $turno->id,
            'venta_id' => $data['venta_id'] ?? null,
            'membresia_id' => $data['membresia_id'] ?? null,
            'importe_centimos' => $data['importe_centimos'],
            'metodo' => $data['metodo'],
            'pagado_en' => now(),
            'clave_solicitud' => $claveSolicitud,
        ]);

        return response()->json($pago, 201);
    }

    public function devoluciones(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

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
        $this->autorizarSede($request, (int) $pago->sede_id);

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Devolucion::where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarSede($request, (int) $existente->sede_id);

            return response()->json($existente);
        }

        if (Devolucion::where('pago_id', $pago->id)->exists()) {
            return response()->json(['message' => 'Este pago ya tiene una devolución registrada.'], 422);
        }

        $turno = TurnoCaja::where('organizacion_id', $organizacionId)
            ->where('sede_id', $pago->sede_id)
            ->findOrFail($data['turno_caja_id']);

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
