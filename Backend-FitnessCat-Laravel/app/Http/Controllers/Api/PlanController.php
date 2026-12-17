<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
            'unidad' => ['required', Rule::in(Plan::UNIDADES)],
            'precio_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $plan = Plan::create([
            'organizacion_id' => $organizacionId,
            'nombre' => $data['nombre'],
            'duracion' => $data['duracion'],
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
            'unidad' => ['sometimes', 'required', Rule::in(Plan::UNIDADES)],
            'precio_centimos' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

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
