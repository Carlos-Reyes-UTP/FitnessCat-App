<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\TurnoCajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TurnoCajaController extends Controller
{
    public function __construct(private TurnoCajaService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['caja.operar', 'ingresos.ver']);

        $query = TurnoCaja::visibles($request->attributes->get('personal_actual'))->with(['movimientos', 'aprobacion', 'sede', 'puntoVenta.area', 'personal.usuario'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('punto_venta_id')) {
            $pv = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($request->integer('punto_venta_id'));
            $this->autorizarAlgunPermiso($request, ['caja.operar', 'ingresos.ver'], (int) $pv->sede_id, (int) $pv->area_id);
            $query->where('punto_venta_id', $pv->id);
        }

        if ($request->boolean('alertas')) {
            $query->conAlertaActiva();
        } elseif ($request->boolean('abiertos', false)) {
            $query->whereNull('cerrado_en');
        }

        return response()->json($query->orderByDesc('abierto_en')->paginate($this->limitePorPagina($request)));
    }

    public function abrir(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'punto_venta_id' => ['nullable', 'integer', Rule::exists('puntos_venta', 'id')->where('organizacion_id', $organizacionId)],
            'apertura_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $sedeId = (int) $data['sede_id'];

        // Si no se indica punto_venta_id, toma el único/primer punto de venta activo de la sede.
        $puntoVenta = isset($data['punto_venta_id'])
            ? PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->findOrFail($data['punto_venta_id'])
            : PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->where('activo', true)->orderBy('id')->firstOrFail();

        if (! $puntoVenta->activo) {
            return response()->json(['message' => 'El punto de venta seleccionado está inactivo.'], 422);
        }

        $this->autorizarPermiso($request, 'caja.operar', $sedeId, (int) $puntoVenta->area_id);

        $turno = $this->servicio->abrir($personalActual, $puntoVenta, (int) $data['apertura_centimos'], $this->planTieneFuncion($request, 'multiples_puntos_venta'));

        return response()->json($turno->load(['sede', 'puntoVenta.area', 'personal.usuario']), 201);
    }

    public function cerrar(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $turno = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarPermiso($request, 'caja.operar', (int) $turno->sede_id, (int) $turno->puntoVenta->area_id);

        $data = $request->validate([
            'observacion' => ['nullable', 'string', 'max:500'],
            'conteo_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $turno = $this->servicio->cerrar($turno, $personalActual, (int) $data['conteo_centimos'], $data['observacion'] ?? null);

        return response()->json([
            'turno' => $turno->load(['sede', 'puntoVenta.area', 'personal.usuario', 'cerradoPor.usuario']),
            'resumen' => $turno->arqueo(),
        ]);
    }
}
