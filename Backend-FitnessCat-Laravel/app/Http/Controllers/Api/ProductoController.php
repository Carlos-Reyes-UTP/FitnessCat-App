<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lote;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Producto::with('lotes')->where('organizacion_id', $organizacionId);

        if (! $request->boolean('incluir_retirados', false)) {
            $query->whereNull('retirado_en');
        }

        if ($request->filled('categoria')) {
            $query->where('categoria', $request->string('categoria'));
        }

        if ($request->filled('buscar')) {
            $termino = '%'.$request->string('buscar')->trim().'%';
            $query->where(function ($q) use ($termino) {
                $q->where('nombre', 'ilike', $termino)
                    ->orWhere('sku', 'ilike', $termino);
            });
        }

        return response()->json($query->orderBy('nombre')->paginate($this->limitePorPagina($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'sku' => [
                'required',
                'string',
                'max:80',
                Rule::unique('productos', 'sku')->where('organizacion_id', $organizacionId),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'precio_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $producto = Producto::create([
            'organizacion_id' => $organizacionId,
            'sku' => trim($data['sku']),
            'nombre' => $data['nombre'],
            'categoria' => $data['categoria'] ?? null,
            'precio_centimos' => $data['precio_centimos'],
        ]);

        return response()->json($producto->load('lotes'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                Rule::unique('productos', 'sku')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($producto->id),
            ],
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'precio_centimos' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        if (isset($data['sku'])) {
            $data['sku'] = trim($data['sku']);
        }

        $producto->update($data);

        return response()->json($producto->fresh('lotes'));
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        $producto->update([
            'retirado_en' => $data['activo'] ? null : now(),
        ]);

        return response()->json($producto->fresh('lotes'));
    }

    public function crearLote(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'codigo' => [
                'required',
                'string',
                'max:80',
                Rule::unique('lotes', 'codigo')
                    ->where('organizacion_id', $organizacionId)
                    ->where('producto_id', $producto->id),
            ],
            'fecha_vencimiento' => ['nullable', 'date'],
        ]);

        $lote = Lote::create([
            'organizacion_id' => $organizacionId,
            'producto_id' => $producto->id,
            'codigo' => trim($data['codigo']),
            'fecha_vencimiento' => $data['fecha_vencimiento'] ?? null,
        ]);

        return response()->json($lote, 201);
    }
}
