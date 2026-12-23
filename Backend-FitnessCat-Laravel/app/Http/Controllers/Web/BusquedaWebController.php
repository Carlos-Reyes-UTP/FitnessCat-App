<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use App\Modules\Ventas\Models\TurnoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusquedaWebController extends Controller
{
    public function productos(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:150'],
            'id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'almacen_id' => ['nullable', 'integer', 'min:1'],
            'turno_caja_id' => ['nullable', 'integer', 'min:1'],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
            'incluir_retirados' => ['nullable', 'boolean'],
        ]);
        $org = (int) $request->attributes->get('organizacion_actual_id');
        $almacenId = $data['almacen_id'] ?? null;
        $turno = null;
        if (! empty($data['turno_caja_id'])) {
            $this->autorizarFuncionPlan($request, 'ventas');
            $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $org)->findOrFail($data['turno_caja_id']);
            $pv = $turno->puntoVenta;
            $this->autorizarPermiso($request, 'ventas.crear', (int) $turno->sede_id, (int) $pv->area_id);
            abort_unless($pv->activo && $pv->vende_productos && $pv->almacen_id && ! $turno->cerrado_en, 422, 'El turno no está disponible para vender.');
            abort_if($almacenId && (int) $almacenId !== (int) $pv->almacen_id, 422, 'El almacén no corresponde al turno.');
            $almacenId = $pv->almacen_id;
        } else {
            $this->autorizarFuncionPlan($request, 'inventario');
            $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);
        }
        if ($almacenId) {
            $almacen = Almacen::where('organizacion_id', $org)->findOrFail($almacenId);
            $this->autorizarSede($request, (int) $almacen->sede_id);
            if (! $turno) {
                $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar'], (int) $almacen->sede_id);
            }
        }

        $query = Producto::with('categoria:id,nombre')->where('organizacion_id', $org)
            ->when($turno || ! $request->boolean('incluir_retirados'), fn ($q) => $q->whereNull('retirado_en'))
            ->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($data['categoria_id'] ?? null, fn ($q, $id) => $q->where('categoria_id', $id));
        if ($turno && $this->planTieneFuncion($request, 'productos_por_punto_venta')) {
            $query->whereIn('id', PuntoVentaProducto::select('producto_id')
                ->where('organizacion_id', $org)->where('punto_venta_id', $turno->punto_venta_id));
        }
        if ($request->filled('sku')) {
            $query->where('sku', $data['sku']);
        } elseif (($term = trim($data['q'] ?? '')) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->where('nombre', 'ilike', $like)->orWhere('sku', 'ilike', $like));
        }
        $page = $query->orderBy('nombre')->orderBy('id')->simplePaginate(20)->withQueryString();
        $stock = $almacenId
            ? Existencia::where('organizacion_id', $org)->where('almacen_id', $almacenId)
                ->whereIn('producto_id', $page->getCollection()->modelKeys())->get()->keyBy('producto_id')
            : collect();
        $page->through(static function (Producto $producto) use ($stock, $almacenId): array {
            $existencia = $stock->get($producto->id);
            $cantidad = $almacenId ? (int) ($existencia?->cantidad ?? 0) : null;
            $precio = (int) $producto->precio_centimos;

            return [
                'id' => $producto->id, 'label' => $producto->nombre,
                'description' => $producto->sku.' · '.($producto->categoria?->nombre ?? 'General'),
                'detail' => 'S/ '.number_format($precio / 100, 2).($cantidad !== null ? ' · Stock: '.$cantidad : ''),
                'nombre' => $producto->nombre, 'sku' => $producto->sku,
                'categoria_id' => $producto->categoria_id, 'categoria' => $producto->categoria?->nombre ?? 'General',
                'precio' => $precio, 'stock' => $cantidad,
                'minimo' => (int) ($existencia?->minimo ?? 0),
                'fecha_vencimiento' => $existencia?->fecha_vencimiento?->format('Y-m-d'),
            ];
        });

        return response()->json($page);
    }

    public function socios(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'id' => ['nullable', 'integer', 'min:1'],
        ]);
        $org = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personal */
        $personal = $request->attributes->get('personal_actual');
        $permitido = ($personal->tieneAlgunPermiso(['membresias.renovar', 'membresias.cobrar']) && $this->planTieneFuncion($request, 'membresias'))
            || ($personal->tienePermiso('ventas.crear') && $this->planTieneFuncion($request, 'ventas'))
            || ($personal->tienePermiso('socios.registrar') && $this->planTieneFuncion($request, 'socios'))
            || ($personal->tienePermiso('accesos.registrar') && $this->planTieneFuncion($request, 'acceso'));
        abort_unless($permitido, 403, 'No tienes permisos para buscar socios.');

        $query = Socio::where('organizacion_id', $org)->whereNull('desactivado_en')
            ->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id));
        if (($term = trim($data['q'] ?? '')) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->where('nombre_completo', 'ilike', $like)->orWhere('numero_socio', 'ilike', $like));
        }
        $page = $query->orderBy('nombre_completo')->orderBy('id')
            ->simplePaginate(20, ['id', 'nombre_completo', 'numero_socio'])->withQueryString();
        $page->through(static fn (Socio $socio): array => [
            'id' => $socio->id, 'label' => $socio->nombre_completo,
            'numero_socio' => $socio->numero_socio,
            'description' => 'N° '.$socio->numero_socio,
        ]);

        return response()->json($page);
    }
}
