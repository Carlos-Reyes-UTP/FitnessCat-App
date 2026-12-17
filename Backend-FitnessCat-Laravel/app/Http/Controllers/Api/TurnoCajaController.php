<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TurnoCajaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['caja.operar', 'ingresos.ver']);

        $query = TurnoCaja::with(['sede', 'puntoVenta.area', 'personal.usuario'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('punto_venta_id')) {
            $pv = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($request->integer('punto_venta_id'));
            $this->autorizarAlgunPermiso($request, ['caja.operar', 'ingresos.ver'], (int) $pv->sede_id, (int) $pv->area_id);
            $query->where('punto_venta_id', $pv->id);
        }

        if ($request->boolean('abiertos', false)) {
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

        $turnoAbierto = TurnoCaja::where('organizacion_id', $organizacionId)
            ->where('sede_id', $sedeId)
            ->where('punto_venta_id', $puntoVenta->id)
            ->whereNull('cerrado_en')
            ->exists();

        if ($turnoAbierto) {
            return response()->json(['message' => 'Ya existe un turno de caja abierto en este punto de venta.'], 422);
        }

        // En plan Básico (sin `multiples_puntos_venta`), solo se permite 1 turno abierto a la vez por sede,
        // incluso si el gimnasio creó varios puntos de venta antes de bajar de plan.
        if (! $this->planTieneFuncion($request, 'multiples_puntos_venta')) {
            $algunTurnoAbiertoEnSede = TurnoCaja::where('organizacion_id', $organizacionId)
                ->where('sede_id', $sedeId)
                ->whereNull('cerrado_en')
                ->exists();

            if ($algunTurnoAbiertoEnSede) {
                return response()->json([
                    'message' => 'Tu plan Básico solo permite un turno de caja abierto a la vez por sede.',
                ], 403);
            }
        }

        $turno = TurnoCaja::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'punto_venta_id' => $puntoVenta->id,
            'personal_id' => $personalActual->id,
            'abierto_en' => now(),
            'apertura_centimos' => $data['apertura_centimos'],
        ]);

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

        if ($turno->cerrado_en !== null) {
            return response()->json(['message' => 'Este turno de caja ya fue cerrado.'], 422);
        }

        $data = $request->validate([
            'conteo_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $turno->update([
            'cerrado_en' => now(),
            'conteo_centimos' => $data['conteo_centimos'],
            'cerrado_por' => $personalActual->id,
        ]);

        $totalPagos = $turno->pagos()->sum('importe_centimos');
        $totalDevoluciones = $turno->devoluciones()
            ->join('pagos', 'pagos.id', '=', 'devoluciones.pago_id')
            ->sum('pagos.importe_centimos');

        return response()->json([
            'turno' => $turno->fresh(['sede', 'puntoVenta.area', 'personal.usuario', 'cerradoPor.usuario']),
            'resumen' => [
                'apertura_centimos' => $turno->apertura_centimos,
                'total_pagos_centimos' => (int) $totalPagos,
                'total_devoluciones_centimos' => (int) $totalDevoluciones,
                'conteo_centimos' => $turno->conteo_centimos,
            ],
        ]);
    }
}
