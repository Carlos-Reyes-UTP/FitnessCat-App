<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ValidaPagos;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Services\VentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VentaController extends Controller
{
    use ValidaPagos;

    public function __construct(private VentaService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver']);

        $query = Venta::with(['sede', 'puntoVenta', 'socio', 'detalles.producto', 'pagos'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('ticket')) {
            $query->porTicket($request->string('ticket')->toString());
        }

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

        $venta = Venta::with(['sede', 'puntoVenta.area', 'socio', 'personal.usuario', 'detalles.producto', 'detalles.almacen', 'pagos.devolucion', 'pagos.devoluciones'])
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
            ...$this->reglasPagos(true),
            'pago' => ['nullable', 'array:metodo,importe_centimos,referencia,clave_solicitud', 'min:1'],
            'pago.referencia' => ['nullable', 'string', 'max:100'],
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

        if (! empty($data['pago']) || isset($data['pagos'])) {
            $this->autorizarPermiso($request, 'ventas.cobrar', $sedeId, $areaId);
        }

        // Sobrescribir el precio de catálogo requiere el permiso `precios.cambiar` en el alcance de la venta.
        $intentaSobrescribirPrecio = collect($data['items'])->contains(
            static fn (array $item): bool => isset($item['precio_unitario_centimos'])
        );

        if ($intentaSobrescribirPrecio) {
            $this->autorizarPermiso($request, 'precios.cambiar', $sedeId, $areaId);
        }

        $venta = $this->servicio->vender($personalActual, $turno, $data);

        return response()->json($venta->load(['puntoVenta', 'detalles.producto', 'detalles.almacen', 'pagos']), $venta->wasRecentlyCreated ? 201 : 200);
    }

    public function anular(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $venta = Venta::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarPermiso($request, 'ventas.anular', (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        $venta = $this->servicio->anular($personalActual, $venta);

        return response()->json($venta->load(['puntoVenta', 'detalles.producto', 'pagos']));
    }
}
