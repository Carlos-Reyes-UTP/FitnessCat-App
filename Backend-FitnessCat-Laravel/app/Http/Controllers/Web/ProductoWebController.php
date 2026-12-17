<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductoWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $query = Producto::with('categoria')->where('organizacion_id', $organizacionId);

        $estado = $request->string('estado', 'activos')->toString();
        if ($estado === 'activos') {
            $query->whereNull('retirado_en');
        } elseif ($estado === 'retirados') {
            $query->whereNotNull('retirado_en');
        }

        if ($request->filled('categoria_id')) {
            $query->where('categoria_id', $request->integer('categoria_id'));
        }

        if ($request->filled('q')) {
            $termino = '%'.trim($request->string('q')->toString()).'%';
            $query->where(static function ($q) use ($termino): void {
                $q->where('nombre', 'ilike', $termino)->orWhere('sku', 'ilike', $termino);
            });
        }

        return view('productos.index', [
            'productos' => $query->orderBy('nombre')->paginate(24)->withQueryString(),
            'categorias' => Categoria::where('organizacion_id', $organizacionId)->orderBy('nombre')->get(),
            'moneda' => $request->attributes->get('personal_actual')?->organizacion?->moneda ?? 'PEN',
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'categoria_id' => $request->integer('categoria_id') ?: '',
                'estado' => $estado,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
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
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        DB::transaction(function () use ($organizacionId, $data): void {
            $producto = Producto::create([
                'organizacion_id' => $organizacionId,
                'sku' => strtoupper(trim($data['sku'])),
                'nombre' => trim($data['nombre']),
                'categoria_id' => ! empty($data['categoria_id']) ? $data['categoria_id'] : null,
                'precio_centimos' => (int) round(((float) $data['precio']) * 100),
            ]);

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
        });

        return back()->with('exito', 'Producto registrado correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'sku' => [
                'required',
                'string',
                'max:80',
                Rule::unique('productos', 'sku')->where('organizacion_id', $organizacionId)->ignore($producto->id),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('organizacion_id', $organizacionId)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        $producto->update([
            'sku' => strtoupper(trim($data['sku'])),
            'nombre' => trim($data['nombre']),
            'categoria_id' => ! empty($data['categoria_id']) ? $data['categoria_id'] : null,
            'precio_centimos' => (int) round(((float) $data['precio']) * 100),
        ]);

        return back()->with('exito', 'Producto actualizado.');
    }

    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);
        $reactivar = $producto->retirado_en !== null;

        $producto->update(['retirado_en' => $reactivar ? null : now()]);

        return back()->with('exito', $reactivar ? 'Producto reactivado.' : 'Producto retirado del catálogo.');
    }
}
