<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PuntoVentaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = PuntoVenta::with(['sede', 'area', 'almacen', 'productos'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('area_id')) {
            $query->where('area_id', $request->integer('area_id'));
        }

        if ($request->has('activo')) {
            $query->where('activo', $request->boolean('activo'));
        }

        return response()->json($query->orderBy('id')->paginate($this->limitePorPagina($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)],
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('puntos_venta', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $request->integer('sede_id')),
            ],
            'vende_membresias' => ['required', 'boolean'],
            'vende_productos' => ['required', 'boolean'],
        ]);

        $sedeId = (int) $data['sede_id'];
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], $sedeId);

        $yaTienePuntoVenta = PuntoVenta::where('organizacion_id', $organizacionId)
            ->where('sede_id', $sedeId)
            ->exists();

        if ($yaTienePuntoVenta) {
            $this->autorizarFuncionPlan($request, 'multiples_puntos_venta', 'Los múltiples puntos de venta requieren el plan Plus o Profesional.');
        }

        if (! $data['vende_membresias'] && ! $data['vende_productos']) {
            return response()->json(['message' => 'El punto de venta debe vender membresías, productos o ambos.'], 422);
        }

        if ($data['vende_productos'] && empty($data['almacen_id'])) {
            return response()->json(['message' => 'Debes indicar un almacen_id cuando el punto de venta vende productos.'], 422);
        }

        if (! $data['vende_productos'] && ! empty($data['almacen_id'])) {
            return response()->json(['message' => 'Un punto de venta exclusivo de membresías debe dejar almacen_id en null.'], 422);
        }

        // Validar que área y almacén pertenezcan a la misma sede
        Area::where('organizacion_id', $organizacionId)
            ->where('sede_id', $sedeId)
            ->findOrFail($data['area_id']);

        if (! empty($data['almacen_id'])) {
            Almacen::where('organizacion_id', $organizacionId)
                ->where('sede_id', $sedeId)
                ->findOrFail($data['almacen_id']);
        }

        $puntoVenta = app(CuotasService::class)->crearPunto([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'area_id' => $data['area_id'],
            'almacen_id' => $data['almacen_id'] ?? null,
            'nombre' => trim($data['nombre']),
            'vende_membresias' => $data['vende_membresias'],
            'vende_productos' => $data['vende_productos'],
            'activo' => true,
        ]);

        return response()->json($puntoVenta->load(['sede', 'area', 'almacen', 'productos']), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $puntoVenta = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $puntoVenta->sede_id);

        $data = $request->validate([
            'nombre' => [
                'sometimes',
                'required',
                'string',
                'max:120',
                Rule::unique('puntos_venta', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $puntoVenta->sede_id)
                    ->ignore($puntoVenta->id),
            ],
            'area_id' => ['sometimes', 'required', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
            'almacen_id' => ['sometimes', 'nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)],
            'vende_membresias' => ['sometimes', 'required', 'boolean'],
            'vende_productos' => ['sometimes', 'required', 'boolean'],
        ]);

        $vendeMembresias = $data['vende_membresias'] ?? $puntoVenta->vende_membresias;
        $vendeProductos = $data['vende_productos'] ?? $puntoVenta->vende_productos;
        $almacenId = array_key_exists('almacen_id', $data) ? $data['almacen_id'] : $puntoVenta->almacen_id;

        if (! $vendeMembresias && ! $vendeProductos) {
            return response()->json(['message' => 'El punto de venta debe vender membresías, productos o ambos.'], 422);
        }

        if ($vendeProductos && empty($almacenId)) {
            return response()->json(['message' => 'Debes indicar un almacen_id cuando el punto de venta vende productos.'], 422);
        }

        if (! $vendeProductos && ! empty($almacenId)) {
            return response()->json(['message' => 'Un punto de venta exclusivo de membresías debe dejar almacen_id en null.'], 422);
        }

        if (isset($data['area_id'])) {
            Area::where('organizacion_id', $organizacionId)
                ->where('sede_id', $puntoVenta->sede_id)
                ->findOrFail($data['area_id']);
        }

        if (! empty($almacenId)) {
            Almacen::where('organizacion_id', $organizacionId)
                ->where('sede_id', $puntoVenta->sede_id)
                ->findOrFail($almacenId);
        }

        if (isset($data['nombre'])) {
            $data['nombre'] = trim($data['nombre']);
        }

        $puntoVenta->update($data);

        return response()->json($puntoVenta->fresh(['sede', 'area', 'almacen', 'productos']));
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $puntoVenta = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $puntoVenta->sede_id);

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        $puntoVenta = app(CuotasService::class)->cambiarEstadoPunto($puntoVenta, (bool) $data['activo']);

        return response()->json($puntoVenta->fresh(['sede', 'area', 'almacen', 'productos']));
    }

    public function sincronizarProductos(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $puntoVenta = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar', 'personal.gestionar'], (int) $puntoVenta->sede_id);
        $this->autorizarFuncionPlan($request, 'productos_por_punto_venta', 'Configurar productos por punto de venta requiere el plan Plus o Profesional.');

        if (! $puntoVenta->activo || ! $puntoVenta->vende_productos) {
            return response()->json(['message' => 'El punto de venta debe estar activo y habilitado para vender productos.'], 422);
        }

        $data = $request->validate([
            'producto_ids' => ['required', 'array'],
            'producto_ids.*' => ['integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $idsValidos = Producto::where('organizacion_id', $organizacionId)
            ->whereIn('id', $data['producto_ids'])
            ->pluck('id')
            ->all();

        DB::transaction(function () use ($organizacionId, $puntoVenta, $idsValidos): void {
            PuntoVentaProducto::where('organizacion_id', $organizacionId)
                ->where('sede_id', $puntoVenta->sede_id)
                ->where('punto_venta_id', $puntoVenta->id)
                ->delete();

            foreach ($idsValidos as $productoId) {
                PuntoVentaProducto::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $puntoVenta->sede_id,
                    'punto_venta_id' => $puntoVenta->id,
                    'producto_id' => $productoId,
                ]);
            }
        });

        return response()->json($puntoVenta->fresh(['sede', 'area', 'almacen', 'productos']));
    }
}
