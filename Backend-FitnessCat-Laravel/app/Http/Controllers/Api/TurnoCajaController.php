<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Personal;
use App\Models\TurnoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TurnoCajaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = TurnoCaja::with(['sede', 'personal.usuario'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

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
            'apertura_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $this->autorizarSede($request, (int) $data['sede_id']);

        $turnoAbierto = TurnoCaja::where('organizacion_id', $organizacionId)
            ->where('sede_id', $data['sede_id'])
            ->whereNull('cerrado_en')
            ->exists();

        if ($turnoAbierto) {
            return response()->json(['message' => 'Ya existe un turno de caja abierto en esta sede.'], 422);
        }

        $turno = TurnoCaja::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'personal_id' => $personalActual->id,
            'abierto_en' => now(),
            'apertura_centimos' => $data['apertura_centimos'],
        ]);

        return response()->json($turno->load(['sede', 'personal.usuario']), 201);
    }

    public function cerrar(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $turno = TurnoCaja::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarSede($request, (int) $turno->sede_id);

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
            'turno' => $turno->fresh(['sede', 'personal.usuario', 'cerradoPor.usuario']),
            'resumen' => [
                'apertura_centimos' => $turno->apertura_centimos,
                'total_pagos_centimos' => (int) $totalPagos,
                'total_devoluciones_centimos' => (int) $totalDevoluciones,
                'conteo_centimos' => $turno->conteo_centimos,
            ],
        ]);
    }
}
