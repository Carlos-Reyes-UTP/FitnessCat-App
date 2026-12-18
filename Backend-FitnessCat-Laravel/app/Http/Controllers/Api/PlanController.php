<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Plan::where('organizacion_id', $organizacionId);

        if (! $request->boolean('incluir_retirados', false)) {
            $query->whereNull('retirado_en');
        }

        return response()->json($query->orderBy('id')->paginate($this->limitePorPagina($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'duracion' => ['required', 'integer', 'min:1'],
            'sesiones' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'hora_inicio' => ['nullable', 'required_with:hora_fin', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'required_with:hora_inicio', 'date_format:H:i', 'after:hora_inicio'],
            'unidad' => ['required', Rule::in(Plan::UNIDADES)],
            'precio_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $plan = Plan::create([
            'organizacion_id' => $organizacionId,
            'nombre' => $data['nombre'],
            'duracion' => $data['duracion'],
            'sesiones' => $data['sesiones'] ?? null, 'hora_inicio' => $data['hora_inicio'] ?? null, 'hora_fin' => $data['hora_fin'] ?? null,
            'unidad' => $data['unidad'],
            'precio_centimos' => $data['precio_centimos'],
        ]);

        return response()->json($plan, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');
        $plan = Plan::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'duracion' => ['sometimes', 'required', 'integer', 'min:1'],
            'sesiones' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'hora_inicio' => ['nullable', 'required_with:hora_fin', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'required_with:hora_inicio', 'date_format:H:i', 'after:hora_inicio'],
            'unidad' => ['sometimes', 'required', Rule::in(Plan::UNIDADES)],
            'precio_centimos' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        if (array_key_exists('hora_inicio', $data) !== array_key_exists('hora_fin', $data)) {
            throw ValidationException::withMessages(['hora_fin' => 'Envía ambas horas para modificar la franja.']);
        }
        $plan->update($data);

        return response()->json($plan->fresh());
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');
        $plan = Plan::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        $plan->update([
            'retirado_en' => $data['activo'] ? null : now(),
        ]);

        return response()->json($plan->fresh());
    }
}
