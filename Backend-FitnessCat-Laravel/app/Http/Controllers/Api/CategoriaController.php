<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Categoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoriaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $categorias = Categoria::where('organizacion_id', $organizacionId)
            ->orderBy('nombre')
            ->paginate($this->limitePorPagina($request));

        return response()->json($categorias);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('categorias', 'nombre')->where('organizacion_id', $organizacionId),
            ],
        ]);

        $categoria = Categoria::create([
            'organizacion_id' => $organizacionId,
            'nombre' => trim($data['nombre']),
        ]);

        return response()->json($categoria, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $categoria = Categoria::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('categorias', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($categoria->id),
            ],
        ]);

        $categoria->update(['nombre' => trim($data['nombre'])]);

        return response()->json($categoria->fresh());
    }
}
