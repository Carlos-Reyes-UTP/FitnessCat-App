<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Organizacion\Models\Area;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AreaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Area::with('sede')
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        return response()->json($query->orderBy('id')->paginate($this->limitePorPagina($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('areas', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $request->integer('sede_id')),
            ],
            'ubicacion' => ['nullable', 'string', 'max:120'],
        ]);

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $data['sede_id']);
        $this->autorizarFuncionPlan($request, 'gestion_areas', 'La gestión de áreas requiere el plan Plus o Profesional.');

        $area = Area::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'nombre' => trim($data['nombre']),
            'ubicacion' => isset($data['ubicacion']) ? trim($data['ubicacion']) : null,
        ]);

        return response()->json($area->load('sede'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $area = Area::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $area->sede_id);
        $this->autorizarFuncionPlan($request, 'gestion_areas', 'La gestión de áreas requiere el plan Plus o Profesional.');

        $data = $request->validate([
            'nombre' => [
                'sometimes',
                'required',
                'string',
                'max:120',
                Rule::unique('areas', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $area->sede_id)
                    ->ignore($area->id),
            ],
            'ubicacion' => ['nullable', 'string', 'max:120'],
        ]);

        if (isset($data['nombre'])) {
            $data['nombre'] = trim($data['nombre']);
        }
        if (array_key_exists('ubicacion', $data) && is_string($data['ubicacion'])) {
            $data['ubicacion'] = trim($data['ubicacion']);
        }

        $area->update($data);

        return response()->json($area->fresh('sede'));
    }
}
