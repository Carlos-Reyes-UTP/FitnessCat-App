<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sede;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SedeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $sedes = Sede::where('organizacion_id', $organizacionId)
            ->orderBy('id')
            ->get();

        return response()->json($sedes);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'codigo' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sedes', 'codigo')->where('organizacion_id', $organizacionId),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'zona_horaria' => ['required', 'string', 'max:64'],
        ]);

        $sede = Sede::create([
            'organizacion_id' => $organizacionId,
            'codigo' => strtoupper($data['codigo']),
            'nombre' => $data['nombre'],
            'zona_horaria' => $data['zona_horaria'],
        ]);

        return response()->json($sede, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $sede = Sede::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'codigo' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('sedes', 'codigo')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($sede->id),
            ],
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'zona_horaria' => ['sometimes', 'required', 'string', 'max:64'],
        ]);

        if (isset($data['codigo'])) {
            $data['codigo'] = strtoupper($data['codigo']);
        }

        $sede->update($data);

        return response()->json($sede->fresh());
    }
}
