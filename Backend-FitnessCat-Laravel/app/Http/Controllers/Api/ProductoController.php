<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Producto::with('categoria')->where('organizacion_id', $organizacionId);

        if (! $request->boolean('incluir_retirados', false)) {
            $query->whereNull('retirado_en');
        }

        if ($request->filled('categoria_id')) {
            $query->where('categoria_id', $request->integer('categoria_id'));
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
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $data = $request->validate([
            'sku' => [
                'required',
                'string',
                'max:80',
                Rule::unique('productos', 'sku')->where('organizacion_id', $organizacionId),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('organizacion_id', $organizacionId)],
            'precio_centimos' => ['required', 'integer', 'min:0'],
        ]);

        $autoHabilitarEnPosUnico = ! $this->planTieneFuncion($request, 'productos_por_punto_venta');

        $producto = DB::transaction(function () use ($organizacionId, $data, $autoHabilitarEnPosUnico): Producto {
            $producto = Producto::create([
                'organizacion_id' => $organizacionId,
                'sku' => trim($data['sku']),
                'nombre' => $data['nombre'],
                'categoria_id' => $data['categoria_id'] ?? null,
                'precio_centimos' => $data['precio_centimos'],
            ]);

            // En plan Básico (sin configuración de productos por POS), se habilita automáticamente en su caja activa.
            if ($autoHabilitarEnPosUnico) {
                $puntosVenta = PuntoVenta::where('organizacion_id', $organizacionId)
                    ->where('activo', true)
                    ->where('vende_productos', true)
                    ->get();

                foreach ($puntosVenta as $pv) {
                    PuntoVentaProducto::firstOrCreate([
                        'organizacion_id' => $organizacionId,
                        'sede_id' => $pv->sede_id,
                        'punto_venta_id' => $pv->id,
                        'producto_id' => $producto->id,
                    ]);
                }
            }

            return $producto->load('categoria');
        });

        return response()->json($producto, 201);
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
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('organizacion_id', $organizacionId)],
            'precio_centimos' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        if (isset($data['precio_centimos'])) {
            $this->autorizarPermiso($request, 'precios.cambiar');
        } else {
            $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);
        }

        if (isset($data['sku'])) {
            $data['sku'] = trim($data['sku']);
        }

        $producto->update($data);

        return response()->json($producto->fresh('categoria'));
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);
        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        $producto->update([
            'retirado_en' => $data['activo'] ? null : now(),
        ]);

        return response()->json($producto->fresh('categoria'));
    }
}
