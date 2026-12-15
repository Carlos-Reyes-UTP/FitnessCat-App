<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizacionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $organizacion = Organizacion::with('sedes')->findOrFail($organizacionId);

        return response()->json($organizacion);
    }

    public function update(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $organizacion = Organizacion::findOrFail($organizacionId);

        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'identificador' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('organizaciones', 'identificador')->ignore($organizacion->id),
            ],
            'moneda' => ['sometimes', 'required', 'string', 'size:3'],
            'ruta_logo' => ['nullable', 'string', 'max:500'],
        ]);

        if (isset($data['identificador'])) {
            $data['identificador'] = strtolower($data['identificador']);
        }
        if (isset($data['moneda'])) {
            $data['moneda'] = strtoupper($data['moneda']);
        }

        $organizacion->update($data);

        return response()->json($organizacion->fresh('sedes'));
    }
}
