<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ValidaPagos;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\PagoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PagoController extends Controller
{
    use ValidaPagos;

    public function __construct(private PagoService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver']);

        $query = Pago::with(['venta.puntoVenta', 'membresia.socio', 'turnoCaja.puntoVenta', 'devolucion', 'devoluciones'])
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
            'abono' => ['sometimes', 'boolean', Rule::prohibitedIf($request->filled('venta_id'))],
            'importe_centimos' => ['required_if:abono,1', 'required_without:pagos', 'integer', 'min:1'],
            ...$this->reglasPagos(),
            'metodo' => ['required_without:pagos', 'string', 'max:50'],
            'referencia' => ['nullable', 'string', 'max:100'],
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

        $pago = $this->servicio->cobrar($personalActual, $turno, $data);

        if ($pago->grupo) {
            $partes = Pago::where('organizacion_id', $organizacionId)->where('grupo', $pago->grupo)->orderBy('id')->get();

            return response()->json(['pagos' => $partes, 'importe_centimos' => $partes->sum('importe_centimos')], $pago->wasRecentlyCreated ? 201 : 200);
        }

        return response()->json($pago, $pago->wasRecentlyCreated ? 201 : 200);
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
            ...$this->reglasDevolucion(),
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

        $devolucion = $this->servicio->devolver($personalActual, $turno, $data);

        return response()->json($devolucion->load('pago'), $devolucion->wasRecentlyCreated ? 201 : 200);
    }
}
