<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlmacenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Almacen::with('sede')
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
                Rule::unique('almacenes', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $request->integer('sede_id')),
            ],
        ]);

        $this->autorizarPermiso($request, 'inventario.ingresar', (int) $data['sede_id']);
        $this->autorizarFuncionPlan($request, 'multiples_almacenes', 'Los múltiples almacenes requieren el plan Plus o Profesional.');

        $almacen = Almacen::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'nombre' => trim($data['nombre']),
            'es_principal' => false,
        ]);

        return response()->json($almacen->load('sede'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $almacen = Almacen::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarPermiso($request, 'inventario.ingresar', (int) $almacen->sede_id);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('almacenes', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $almacen->sede_id)
                    ->ignore($almacen->id),
            ],
        ]);

        $almacen->update(['nombre' => trim($data['nombre'])]);

        return response()->json($almacen->fresh('sede'));
    }
}
